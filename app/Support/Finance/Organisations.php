<?php

namespace App\Support\Finance;

use App\Models\Invoice;
use App\Models\JournalLine;
use App\Models\Organisation;
use App\Models\Payment;
use App\Support\Accounting\AccountingException;
use Illuminate\Support\Facades\DB;

/**
 * The address book of organisations (V11, 0.37; the suppliers of 0.33 are part of it): name, address, contact person,
 * e-mail, VAT number (UID), IBAN (encrypted), BIC, the customer number of the organisation at a supplier, a note, and
 * what the entry is – supplier, customer or both. Names are unique without regard to case (MariaDB/MySQL compare them so),
 * so REST and MCP can name an organisation by it. An organisation with invoices, supplier invoices, payments or bookings
 * is switched off instead of deleted: the books keep who was paid and who paid.
 */
class Organisations
{
    /** Lengths of the text fields (the columns of organisations). */
    private const array LENGTHS = ['address' => 500, 'email' => 190, 'customer_number' => 60, 'note' => 2000, 'vat_id' => 20, 'contact_person' => 120];

    /** @param  array<string, mixed>  $data */
    public function create(array $data): Organisation
    {
        return DB::transaction(function () use ($data) {
            $values = $this->values($data, null);
            $values += ['is_supplier' => false, 'is_customer' => false];
            if (! $values['is_supplier'] && ! $values['is_customer']) {
                throw new AccountingException((string) __('organisations.errors.kind'));
            }

            return Organisation::query()->create($values);
        });
    }

    /**
     * Changes the given fields; an IBAN of null or "" removes it only when "iban" is given. An organisation stays a supplier
     * while it has supplier invoices and a customer while it has invoices.
     *
     * @param  array<string, mixed>  $data
     */
    public function update(Organisation $organisation, array $data): Organisation
    {
        return DB::transaction(function () use ($organisation, $data) {
            Organisation::query()->whereKey($organisation->id)->lockForUpdate()->first();
            $values = $this->values($data, $organisation);
            $supplier = $values['is_supplier'] ?? $organisation->is_supplier;
            $customer = $values['is_customer'] ?? $organisation->is_customer;
            if (! $supplier && ! $customer) {
                throw new AccountingException((string) __('organisations.errors.kind'));
            }
            if (! $supplier && $organisation->invoices()->exists()) {
                throw new AccountingException((string) __('organisations.errors.still_supplier'));
            }
            if (! $customer && $organisation->customerInvoices()->exists()) {
                throw new AccountingException((string) __('organisations.errors.still_customer'));
            }
            $organisation->forceFill($values)->save();

            return $organisation;
        });
    }

    /** Why the organisation cannot be deleted, or null. */
    public function whyNotDelete(Organisation $organisation): ?string
    {
        $used = $organisation->invoices()->exists() || $organisation->customerInvoices()->exists()
            || Payment::query()->where('organisation_id', $organisation->id)->exists()
            || JournalLine::query()->where(fn ($q) => $q->where('supplier_id', $organisation->id)->orWhere('organisation_id', $organisation->id))->exists();

        return $used ? (string) __('organisations.errors.delete') : null;
    }

    public function delete(Organisation $organisation): void
    {
        DB::transaction(function () use ($organisation) {
            Organisation::query()->whereKey($organisation->id)->lockForUpdate()->first();
            if (($why = $this->whyNotDelete($organisation)) !== null) {
                throw new AccountingException($why);
            }
            $organisation->delete();
        });
    }

    /**
     * What is open with the organisation in cents: what it owes (receivables less its credits) and what is owed to it as a
     * supplier – from the invoices, so also without the accounting.
     *
     * @return array{receivable: int, payable: int}
     */
    public static function open(Organisation $organisation): array
    {
        $receivable = (int) Invoice::query()->where('organisation_id', $organisation->id)->where('type', 'invoice')->whereIn('status', ['issued', 'partially_paid'])
            ->sum(DB::raw('total_cents - paid_cents'));
        $credits = (int) Payment::query()->where('organisation_id', $organisation->id)->whereNull('invoice_id')->where('match', 'credit')->sum('amount_cents');
        $payable = 0;
        foreach ($organisation->invoices()->whereIn('status', ['open', 'partially_paid'])->get() as $invoice) {
            $payable += $invoice->openCents();
        }

        return ['receivable' => $receivable - $credits, 'payable' => $payable];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function values(array $data, ?Organisation $organisation): array
    {
        $values = [];
        if ($organisation === null || array_key_exists('name', $data)) {
            $name = mb_substr(trim((string) ($data['name'] ?? '')), 0, 120);
            $taken = $name !== '' && Organisation::query()->whereRaw('LOWER(name) = ?', [mb_strtolower($name)])
                ->when($organisation !== null, fn ($q) => $q->whereKeyNot($organisation?->id))->exists();
            if ($name === '' || $taken) {
                throw new AccountingException((string) __($name === '' ? 'organisations.errors.name_missing' : 'organisations.errors.name'));
            }
            $values['name'] = $name;
        }
        foreach (self::LENGTHS as $field => $length) {
            if (array_key_exists($field, $data)) {
                $value = trim((string) $data[$field]);
                $values[$field] = $value === '' ? null : mb_substr($value, 0, $length);
            }
        }
        if (isset($values['vat_id'])) {
            $values['vat_id'] = strtoupper(str_replace(' ', '', (string) $values['vat_id']));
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
        foreach (['active', 'is_supplier', 'is_customer', 'postal_mail'] as $flag) {
            if (array_key_exists($flag, $data) && $data[$flag] !== null) {
                $values[$flag] = (bool) $data[$flag];
            }
        }

        return $values;
    }
}
