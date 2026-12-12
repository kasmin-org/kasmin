<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\NormalisesEmails;
use App\Support\Finance\Iban;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * An entry of the address book (V11, 0.37): a firm, an organiser, a municipality – an organisation outside the people of
 * the organisation. It is a supplier (it sends supplier invoices, 0.33), a customer (it gets invoices and credit notes) or
 * both. Kept apart from the people on purpose: organisations are no members, get no portal, no mailings and count in no
 * statistics. The IBAN is stored encrypted and never written into the audit log.
 *
 * @property int $id
 * @property string $name
 * @property string|null $address several lines: street, postal code and town, country
 * @property string|null $email
 * @property string|null $iban encrypted
 * @property string|null $bic
 * @property string|null $customer_number the number of the organisation at the supplier
 * @property string|null $vat_id the VAT number (UID) of the organisation
 * @property string|null $contact_person
 * @property string|null $note
 * @property bool $active
 * @property bool $is_supplier
 * @property bool $is_customer
 * @property bool $postal_mail invoices and reminders go by letter (V10), also when it has an e-mail address
 */
class Organisation extends BaseModel
{
    use Auditable, NormalisesEmails;

    protected $guarded = ['id'];

    /** The IBAN is confidential: never in arrays, JSON or the audit log. */
    protected $hidden = ['iban'];

    protected $attributes = ['active' => true, 'is_supplier' => false, 'is_customer' => false, 'postal_mail' => false];

    protected function casts(): array
    {
        return ['iban' => 'encrypted', 'active' => 'boolean', 'is_supplier' => 'boolean', 'is_customer' => 'boolean', 'postal_mail' => 'boolean'];
    }

    /** @return HasMany<SupplierInvoice, $this> the invoices it sent the organisation (as a supplier) */
    public function invoices(): HasMany
    {
        return $this->hasMany(SupplierInvoice::class, 'supplier_id');
    }

    /** @return HasMany<Invoice, $this> the invoices and credit notes the organisation sent it (as a customer) */
    public function customerInvoices(): HasMany
    {
        return $this->hasMany(Invoice::class);
    }

    /** @param  Builder<Organisation>  $query */
    public function scopeSuppliers(Builder $query): void
    {
        $query->where('is_supplier', true);
    }

    /** @param  Builder<Organisation>  $query */
    public function scopeCustomers(Builder $query): void
    {
        $query->where('is_customer', true);
    }

    public function maskedIban(): ?string
    {
        return Iban::mask($this->iban);
    }

    /**
     * The lines of the address on a letter or an invoice, below the name: "z. H." the contact person, then the address as
     * it is entered (DIN 5008 / ÖNORM A 1080 put the recipient's name first, the person to the attention of below it).
     */
    public function addressLines(?string $locale = null): string
    {
        $lines = [];
        if (filled($this->contact_person)) {
            $lines[] = __('organisations.attention', ['name' => (string) $this->contact_person], $locale);
        }
        foreach (preg_split('/\R/', trim((string) $this->address)) ?: [] as $line) {
            if (trim($line) !== '') {
                $lines[] = trim($line);
            }
        }

        return implode("\n", $lines);
    }

    public function hasAddress(): bool
    {
        return trim((string) $this->address) !== '';
    }

    /** @return list<string> */
    public function emailAttributes(): array
    {
        return ['email'];
    }
}
