<?php

namespace App\Http\Controllers\Api;

use App\Models\Account;
use App\Models\JournalLine;
use App\Models\Supplier;
use App\Support\Accounting\Suppliers;
use App\Support\Api\ApiContext;
use App\Support\Finance\Iban;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Suppliers (0.33): who sends the organisation invoices. Referenced by id or exact name. The IBAN is only shown masked;
 * a supplier with invoices or bookings is switched off (active false) instead of deleted. Scopes: finance:read,
 * finance:write. Via MCP, giving a supplier an IBAN or another one also needs approvals:decide: the IBAN decides where
 * money goes, so an AI assistant never changes it on its own (removing it is always possible).
 */
class SuppliersController extends AccountingController
{
    /** All suppliers by name, with the masked IBAN, what is still owed to them and their number of invoices. Filter active, search. */
    public function index(Request $request): JsonResponse
    {
        $this->scope('finance:read');
        $data = $request->validate(['active' => ['sometimes', 'boolean'], 'search' => ['sometimes', 'nullable', 'string', 'max:100']]);
        $suppliers = Supplier::query()->withCount('invoices')
            ->when(array_key_exists('active', $data), fn ($q) => $q->where('active', (bool) $data['active']))
            ->when($data['search'] ?? null, fn ($q, $search) => $q->where('name', 'like', '%'.$search.'%'))
            ->orderBy('name')->get();

        return response()->json(['data' => $suppliers->map(fn (Supplier $s) => self::supplier($s))->values()]);
    }

    /** Creates a supplier: name (unique), address, email, iban, bic, customer_number, note, active. */
    public function store(Request $request): JsonResponse
    {
        $this->scope('finance:write');
        // The rules are written here (not in a helper), so that the OpenAPI document shows them.
        $data = self::values($request->validate([
            'name' => ['required', 'string', 'max:120'], 'address' => ['nullable', 'string', 'max:500'], 'email' => ['nullable', 'email', 'max:190'],
            'iban' => ['nullable', 'string', 'max:42'], 'bic' => ['nullable', 'string', 'max:11'], 'customer_number' => ['nullable', 'string', 'max:60'],
            'note' => ['nullable', 'string', 'max:2000'], 'active' => ['sometimes', 'boolean'],
        ]));
        self::guardIban(null, $data);
        $supplier = app(Suppliers::class)->create($data);

        return response()->json(['data' => self::supplier($supplier->refresh()->loadCount('invoices'))], 201);
    }

    /** Changes the fields that are sent; iban null or "" removes the saved IBAN. */
    public function update(Request $request, string $supplier): JsonResponse
    {
        $this->scope('finance:write');
        $model = $this->find(Supplier::class, $supplier, 'supplier', true);
        $data = self::values($request->validate([
            'name' => ['sometimes', 'string', 'max:120'], 'address' => ['sometimes', 'nullable', 'string', 'max:500'], 'email' => ['sometimes', 'nullable', 'email', 'max:190'],
            'iban' => ['sometimes', 'nullable', 'string', 'max:42'], 'bic' => ['sometimes', 'nullable', 'string', 'max:11'],
            'customer_number' => ['sometimes', 'nullable', 'string', 'max:60'], 'note' => ['sometimes', 'nullable', 'string', 'max:2000'], 'active' => ['sometimes', 'boolean'],
        ]));
        self::guardIban($model, $data);
        app(Suppliers::class)->update($model, $data);

        return response()->json(['data' => self::supplier($model->refresh()->loadCount('invoices'))]);
    }

    /** Deletes a supplier without invoices and bookings; otherwise 422 (switch it off instead). */
    public function destroy(string $supplier): JsonResponse
    {
        $this->scope('finance:write');
        app(Suppliers::class)->delete($this->find(Supplier::class, $supplier, 'supplier', true));

        return response()->json(['data' => null]);
    }

    /**
     * Via MCP without approvals:decide a supplier gets no IBAN and no other one (a prompt injection must not send the next
     * payment elsewhere); the same IBAN again and removing it are fine.
     *
     * @param  array<string, mixed>  $data
     *
     * @throws AuthorizationException
     */
    private static function guardIban(?Supplier $supplier, array $data): void
    {
        if (! array_key_exists('iban', $data) || ! ApiContext::viaMcp() || ApiContext::allows('approvals:decide')) {
            return;
        }
        $iban = Iban::normalise((string) $data['iban']);
        if ($iban !== '' && $iban !== Iban::normalise((string) $supplier?->iban)) {
            throw new AuthorizationException('Via MCP, giving a supplier an IBAN or another one needs the scope approvals:decide.');
        }
    }

    /**
     * The fields that were sent, as the service takes them.
     *
     * @param  array<string, mixed>  $data
     * @return array{name?: string|null, address?: string|null, email?: string|null, iban?: string|null, bic?: string|null, customer_number?: string|null, note?: string|null, active?: bool|null}
     */
    private static function values(array $data): array
    {
        $values = [];
        foreach (['name', 'address', 'email', 'iban', 'bic', 'customer_number', 'note'] as $field) {
            if (array_key_exists($field, $data)) {
                $values[$field] = $data[$field] === null ? null : (string) $data[$field];
            }
        }
        if (array_key_exists('active', $data)) {
            $values['active'] = (bool) $data['active'];
        }

        return $values;
    }

    /** @return array<string, mixed> */
    public static function supplier(Supplier $s): array
    {
        $payables = Account::query()->where('system_key', 'supplier_payables')->value('id');
        $lines = JournalLine::query()->where('account_id', $payables)->where('supplier_id', $s->id);
        $open = (int) (clone $lines)->sum('credit_cents') - (int) (clone $lines)->sum('debit_cents');

        return [
            'id' => $s->id, 'name' => $s->name, 'address' => $s->address, 'email' => $s->email, 'iban' => $s->maskedIban(), 'bic' => $s->bic,
            'customer_number' => $s->customer_number, 'note' => $s->note, 'active' => $s->active, 'open' => $open / 100,
            'invoices' => (int) ($s->getAttribute('invoices_count') ?? $s->invoices()->count()), 'deletable' => app(Suppliers::class)->whyNotDelete($s) === null,
        ];
    }
}
