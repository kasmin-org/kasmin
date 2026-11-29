<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Support\Finance\Iban;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * A supplier (Lieferant, 0.33): a firm or a person outside the organisation who sends invoices – a camp house, a bus
 * company, a shop. Kept apart from the people of the organisation on purpose: suppliers are no members, get no portal,
 * no mailings and count in no statistics. The IBAN is stored encrypted and never written into the audit log.
 *
 * @property int $id
 * @property string $name
 * @property string|null $address
 * @property string|null $email
 * @property string|null $iban encrypted
 * @property string|null $bic
 * @property string|null $customer_number the number of the organisation at the supplier
 * @property string|null $note
 * @property bool $active
 */
class Supplier extends Model
{
    use Auditable;

    protected $guarded = ['id'];

    /** The IBAN is confidential: never in arrays, JSON or the audit log. */
    protected $hidden = ['iban'];

    protected function casts(): array
    {
        return ['iban' => 'encrypted', 'active' => 'boolean'];
    }

    /** @return HasMany<SupplierInvoice, $this> */
    public function invoices(): HasMany
    {
        return $this->hasMany(SupplierInvoice::class);
    }

    public function maskedIban(): ?string
    {
        return Iban::mask($this->iban);
    }
}
