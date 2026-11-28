<?php

namespace App\Http\Controllers\Api;

use App\Models\Account;
use App\Models\JournalLine;
use App\Models\Supplier;
use App\Support\Accounting\Suppliers;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

/**
 * Suppliers (0.33): who sends the organisation invoices. Referenced by id or exact name. The IBAN is only shown masked;
 * a supplier with invoices or bookings is switched off (active false) instead of deleted. Scopes: finance:read,
 * finance:write.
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
        $supplier = app(Suppliers::class)->create($this->data($request, true));

        return response()->json(['data' => self::supplier($supplier->refresh()->loadCount('invoices'))], 201);
    }

    /** Changes the fields that are sent; iban null or "" removes the saved IBAN. */
    public function update(Request $request, string $supplier): JsonResponse
    {
        $this->scope('finance:write');
        $model = $this->find(Supplier::class, $supplier, 'supplier', true);
        app(Suppliers::class)->update($model, $this->data($request, false));

        return response()->json(['data' => self::supplier($model->refresh()->loadCount('invoices'))]);
    }

    /** Deletes a supplier without invoices and bookings; otherwise 422 (switch it off instead). */
    public function destroy(string $supplier): JsonResponse
    {
        $this->scope('finance:write');
        app(Suppliers::class)->delete($this->find(Supplier::class, $supplier, 'supplier', true));

        return response()->json(['data' => null]);
    }

    /** @return array{name?: string|null, address?: string|null, email?: string|null, iban?: string|null, bic?: string|null, customer_number?: string|null, note?: string|null, active?: bool|null} */
    private function data(Request $request, bool $create): array
    {
        $sometimes = $create ? [] : ['sometimes'];
        $data = $request->validate([
            'name' => [...($create ? ['required'] : ['sometimes']), 'string', 'max:120'], 'address' => [...$sometimes, 'nullable', 'string', 'max:500'],
            'email' => [...$sometimes, 'nullable', 'email', 'max:190'], 'iban' => [...$sometimes, 'nullable', 'string', 'max:42'], 'bic' => [...$sometimes, 'nullable', 'string', 'max:11'],
            'customer_number' => [...$sometimes, 'nullable', 'string', 'max:60'], 'note' => [...$sometimes, 'nullable', 'string', 'max:2000'], 'active' => ['sometimes', 'boolean'],
        ]);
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
