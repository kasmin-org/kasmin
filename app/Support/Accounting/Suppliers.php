<?php

namespace App\Support\Accounting;

use App\Models\JournalLine;
use App\Models\Supplier;
use App\Support\Finance\Iban;
use Illuminate\Support\Facades\DB;

/**
 * Suppliers (0.33): a small register of their own – name, address, e-mail, IBAN (encrypted), BIC, the customer number of
 * the organisation and a note. Names are unique, so REST and MCP can name a supplier by it. A supplier with invoices or
 * bookings is switched off instead of deleted: the books keep who was paid.
 */
class Suppliers
{
    /**
     * @param  array{name?: string|null, address?: string|null, email?: string|null, iban?: string|null, bic?: string|null, customer_number?: string|null, note?: string|null, active?: bool|null}  $data
     */
    public function create(array $data): Supplier
    {
        return DB::transaction(fn () => Supplier::query()->create($this->values($data, null)));
    }

    /**
     * Changes the given fields; an IBAN of null or "" removes it only when "iban" is given.
     *
     * @param  array{name?: string|null, address?: string|null, email?: string|null, iban?: string|null, bic?: string|null, customer_number?: string|null, note?: string|null, active?: bool|null}  $data
     */
    public function update(Supplier $supplier, array $data): Supplier
    {
        $supplier->forceFill($this->values($data, $supplier))->save();

        return $supplier;
    }

    /** Why the supplier cannot be deleted, or null. */
    public function whyNotDelete(Supplier $supplier): ?string
    {
        $used = $supplier->invoices()->exists() || JournalLine::query()->where('supplier_id', $supplier->id)->exists();

        return $used ? (string) __('accounting.errors.supplier_delete') : null;
    }

    public function delete(Supplier $supplier): void
    {
        DB::transaction(function () use ($supplier) {
            Supplier::query()->whereKey($supplier->id)->lockForUpdate()->first();
            if (($why = $this->whyNotDelete($supplier)) !== null) {
                throw new AccountingException($why);
            }
            $supplier->delete();
        });
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function values(array $data, ?Supplier $supplier): array
    {
        $values = [];
        if ($supplier === null || array_key_exists('name', $data)) {
            $name = mb_substr(trim((string) ($data['name'] ?? '')), 0, 120);
            // Names are compared without case, as MariaDB/MySQL do: "Bus Ltd" and "bus ltd" are one supplier.
            $taken = $name !== '' && Supplier::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])->when($supplier !== null, fn ($q) => $q->whereKeyNot($supplier?->id))->exists();
            if ($name === '' || $taken) {
                throw AccountingException::because($name === '' ? 'supplier_name_missing' : 'supplier_name');
            }
            $values['name'] = $name;
        }
        foreach (['address' => 500, 'email' => 190, 'customer_number' => 60, 'note' => 2000] as $field => $length) {
            if (array_key_exists($field, $data)) {
                $value = trim((string) $data[$field]);
                $values[$field] = $value === '' ? null : mb_substr($value, 0, $length);
            }
        }
        if (array_key_exists('bic', $data)) {
            $bic = strtoupper(str_replace(' ', '', trim((string) $data['bic'])));
            $values['bic'] = $bic === '' ? null : substr($bic, 0, 11);
        }
        if (array_key_exists('iban', $data)) {
            $iban = Iban::normalise((string) $data['iban']);
            if ($iban !== '' && ! Iban::valid($iban)) {
                throw AccountingException::because('iban');
            }
            $values['iban'] = $iban === '' ? null : $iban;
        }
        if (array_key_exists('active', $data) && $data['active'] !== null) {
            $values['active'] = (bool) $data['active'];
        }

        return $values;
    }
}
