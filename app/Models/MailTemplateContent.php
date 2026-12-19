<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * The text of a mail template; a template has one.
 *
 * @property int $mail_template_id
 * @property string $locale the language of the installation when it was written
 * @property string $subject
 * @property string $html
 * @property string|null $text
 */
class MailTemplateContent extends BaseModel
{
    protected $guarded = ['id'];

    /** @return BelongsTo<MailTemplate, $this> */
    public function template(): BelongsTo
    {
        return $this->belongsTo(MailTemplate::class, 'mail_template_id');
    }
}
