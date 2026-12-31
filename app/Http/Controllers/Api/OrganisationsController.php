<?php

namespace App\Http\Controllers\Api;

use App\Models\Organisation;
use App\Support\Api\ApiContext;
use App\Support\Finance\BicCode;
use App\Support\Finance\Iban;
use App\Support\Finance\Organisations;
use App\Support\Input\EmailWithDomain;
use App\Support\Mail\Letters;
use Dedoc\Scramble\Attributes\BodyParameter;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

/**
 * The address book of organisations (0.37; before: /accounting/suppliers): firms, organisers and municipalities, each
 * a supplier of supplier invoices, a customer of invoices and credit notes, or both. Referenced by id or exact name. The
 * IBAN is only shown masked; an organisation with documents or bookings is switched off (active false) instead of deleted.
 * Also without the accounting. Scopes: finance:read, finance:write. A token for AI assistants needs approvals:decide to give
 * an organisation an IBAN or another one (on REST as on MCP): the IBAN decides where money goes, so an AI assistant never changes it on its own (removing
 * it is always possible).
 */
class OrganisationsController extends AccountingController
{
    /**
     * All organisations by name, with the masked IBAN, what they still owe (receivable) and what is still owed to them
     * (payable), and their number of invoices. Filter kind (supplier, customer), active, search (name, contact, e-mail, VAT).
     */
    public function index(Request $request): JsonResponse
    {
        $this->scope('finance:read');
        $data = $request->validate([
            'kind' => ['sometimes', 'nullable', Rule::in(['supplier', 'customer'])], 'active' => ['sometimes', 'boolean'],
            'search' => ['sometimes', 'nullable', 'string', 'max:100'],
        ]);
        $organisations = Organisation::query()->withCount(['invoices', 'customerInvoices'])
            ->when(($data['kind'] ?? null) === 'supplier', fn ($q) => $q->where('is_supplier', true))
            ->when(($data['kind'] ?? null) === 'customer', fn ($q) => $q->where('is_customer', true))
            ->when(array_key_exists('active', $data), fn ($q) => $q->where('active', (bool) $data['active']))
            ->when($data['search'] ?? null, fn ($q, $search) => $q->where(fn ($q) => $q->where('name', 'like', '%'.$search.'%')
                ->orWhere('contact_person', 'like', '%'.$search.'%')->orWhere('email', 'like', '%'.$search.'%')->orWhere('vat_id', 'like', '%'.$search.'%')))
            ->orderBy('name')->get();

        return response()->json(['data' => $organisations->map(fn (Organisation $o) => self::organisation($o))->values()]);
    }

    /** One organisation (id or exact name). */
    public function show(string $organisation): JsonResponse
    {
        $this->scope('finance:read');

        return response()->json(['data' => self::organisation($this->find(Organisation::class, $organisation, 'organisation', true)->loadCount(['invoices', 'customerInvoices']))]);
    }

    /**
     * Creates an organisation: name (unique), is_supplier and/or is_customer (at least one), contact_person, address (several
     * lines), email, postal_mail (invoices by letter), vat_id, iban, bic, customer_number, note, active.
     */
    #[BodyParameter('active', 'false: the organisation is kept but no longer offered (default true).', type: 'boolean')]
    public function store(Request $request): JsonResponse
    {
        $this->scope('finance:write');
        // The rules are written here (not in a helper), so that the OpenAPI document shows them.
        $data = self::values($request->validate([
            'name' => ['required', 'string', 'max:120'], 'is_supplier' => ['sometimes', 'boolean'], 'is_customer' => ['sometimes', 'boolean'],
            'contact_person' => ['nullable', 'string', 'max:120'], 'address' => ['nullable', 'string', 'max:500'], 'email' => ['nullable', 'email', new EmailWithDomain, 'max:190'],
            'postal_mail' => ['sometimes', 'boolean', Letters::markRule()], 'vat_id' => ['nullable', 'string', 'max:20'],
            'iban' => ['nullable', 'string', 'max:'.Iban::LONGEST_TEXT], 'bic' => ['nullable', 'string', 'max:'.BicCode::LONGEST_TEXT, new BicCode], 'customer_number' => ['nullable', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:2000'], 'active' => ['sometimes', 'boolean'],
        ]));
        self::guardIban(null, $data);
        $organisation = app(Organisations::class)->create($data);

        return response()->json(['data' => self::organisation($organisation->refresh()->loadCount(['invoices', 'customerInvoices']))], 201);
    }

    /** Changes the fields that are sent; iban null or "" removes the saved IBAN. */
    public function update(Request $request, string $organisation): JsonResponse
    {
        $this->scope('finance:write');
        $model = $this->find(Organisation::class, $organisation, 'organisation', true);
        $data = self::values($request->validate([
            'name' => ['sometimes', 'string', 'max:120'], 'is_supplier' => ['sometimes', 'boolean'], 'is_customer' => ['sometimes', 'boolean'],
            'contact_person' => ['sometimes', 'nullable', 'string', 'max:120'], 'address' => ['sometimes', 'nullable', 'string', 'max:500'],
            'email' => ['sometimes', 'nullable', 'email', new EmailWithDomain($model->email), 'max:190'], 'postal_mail' => ['sometimes', 'boolean', Letters::markRule()], 'vat_id' => ['sometimes', 'nullable', 'string', 'max:20'],
            'iban' => ['sometimes', 'nullable', 'string', 'max:'.Iban::LONGEST_TEXT], 'bic' => ['sometimes', 'nullable', 'string', 'max:'.BicCode::LONGEST_TEXT, new BicCode($model->bic)],
            'customer_number' => ['sometimes', 'nullable', 'string', 'max:60'], 'note' => ['sometimes', 'nullable', 'string', 'max:2000'], 'active' => ['sometimes', 'boolean'],
        ]));
        self::guardIban($model, $data);
        app(Organisations::class)->update($model, $data);

        return response()->json(['data' => self::organisation($model->refresh()->loadCount(['invoices', 'customerInvoices']))]);
    }

    /** Deletes an organisation without documents and bookings; otherwise 422 (switch it off instead). */
    public function destroy(string $organisation): JsonResponse
    {
        $this->scope('finance:write');
        app(Organisations::class)->delete($this->find(Organisation::class, $organisation, 'organisation', true));

        return response()->json(['data' => null]);
    }

    /**
     * A token for AI assistants without approvals:decide gives an organisation no IBAN and no other one, on REST as on MCP
     * (a prompt injection must not send the next payment elsewhere); the same IBAN again and removing it are fine.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     */
    private static function guardIban(?Organisation $organisation, array $data): void
    {
        if (! array_key_exists('iban', $data)) {
            return;
        }
        $iban = Iban::normalise((string) $data['iban']);
        if ($iban !== '' && $iban !== Iban::normalise((string) $organisation?->iban)) {
            ApiContext::requireApprovalRightForAi('give an organisation an IBAN or another one');
        }
    }

    /**
     * The fields that were sent, as the service takes them.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private static function values(array $data): array
    {
        $values = [];
        foreach (['name', 'address', 'email', 'iban', 'bic', 'customer_number', 'note', 'vat_id', 'contact_person'] as $field) {
            if (array_key_exists($field, $data)) {
                $values[$field] = $data[$field] === null ? null : (string) $data[$field];
            }
        }
        foreach (['active', 'is_supplier', 'is_customer', 'postal_mail'] as $flag) {
            if (array_key_exists($flag, $data)) {
                $values[$flag] = (bool) $data[$flag];
            }
        }

        return $values;
    }

    /** @return array<string, mixed> */
    public static function organisation(Organisation $o): array
    {
        $open = Organisations::open($o);

        return [
            'id' => $o->id, 'name' => $o->name, 'is_supplier' => $o->is_supplier, 'is_customer' => $o->is_customer, 'contact_person' => $o->contact_person,
            'address' => $o->address, 'email' => $o->email, 'postal_mail' => $o->postal_mail, 'vat_id' => $o->vat_id, 'iban' => $o->maskedIban(), 'bic' => $o->bic,
            'customer_number' => $o->customer_number, 'note' => $o->note, 'active' => $o->active,
            'receivable' => $open['receivable'] / 100, 'payable' => $open['payable'] / 100, 'open' => $open['payable'] / 100,
            'invoices' => (int) ($o->getAttribute('invoices_count') ?? $o->invoices()->count()),
            'customer_invoices' => (int) ($o->getAttribute('customer_invoices_count') ?? $o->customerInvoices()->count()),
            'deletable' => app(Organisations::class)->whyNotDelete($o) === null,
        ];
    }
}
