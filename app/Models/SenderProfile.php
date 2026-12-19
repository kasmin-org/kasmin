<?php

namespace App\Models;

use App\Models\Concerns\Auditable;
use App\Models\Concerns\NormalisesEmails;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * From name/address and reply-to, bound to a mail account; templates choose a profile (MS03).
 *
 * @property int $id
 * @property string $name
 * @property string $from_name
 * @property string $from_address
 * @property string|null $reply_to
 * @property int $mail_account_id
 */
class SenderProfile extends BaseModel
{
    use Auditable, NormalisesEmails;

    protected $guarded = ['id'];

    /** @return BelongsTo<MailAccount, $this> */
    public function account(): BelongsTo
    {
        return $this->belongsTo(MailAccount::class, 'mail_account_id');
    }

    /** The sender of the installation – name, address and reply-to that every mail goes out with. There is one. */
    public static function main(): ?self
    {
        return self::query()->orderBy('id')->first();
    }

    /** @return list<string> */
    public function emailAttributes(): array
    {
        return ['from_address', 'reply_to'];
    }
}
