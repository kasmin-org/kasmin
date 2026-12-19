<?php

namespace App\Support\Mail;

use App\Models\DocumentTemplate;
use App\Models\Invoice;
use App\Models\MailTemplate;
use App\Models\Organisation;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\Documents\Blocks;
use App\Support\Documents\DocumentContext;
use App\Support\Documents\DocumentHtml;
use App\Support\Documents\DocumentRenderer;
use App\Support\Documents\DocumentTemplates;
use App\Support\Finance\InvoicePdf;
use App\Support\Settings;
use Closure;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use RuntimeException;

/**
 * Letters for people without e-mail (V10, 0.37). What Kasmin would mail to a person or an organisation "by post" – an
 * invoice, a reminder, an invitation, a mailing, a mail of an automation – is an entry of the mail log on the channel
 * "post" with the status "print": the page "To print" collects them. They are printed together as one PDF – every letter
 * on its own pages with the address in the window of a window envelope (DIN 5008 form B / ÖNORM A 1080: 20 mm from the
 * left, 45 mm from the top), its invoices behind it – and then marked as printed. The address is the one the person or
 * organisation has when the letter is printed, so a corrected address is on the letter. Since package 20 the letter and its
 * invoices are printed with their templates (App\Support\Documents).
 *
 * @phpstan-import-type Context from DocumentContext
 */
class Letters
{
    /** N11 (34): "Use letters by post" in the global settings, off by default; off, Kasmin only writes e-mails. */
    public const string SETTING = 'use_letters';

    public static function used(): bool
    {
        return Settings::bool(self::SETTING);
    }

    /**
     * A text that mentions letters, or its variant without them ("…_without_letters") while they are not used.
     *
     * @param  array<string, int|string>  $with
     */
    public static function text(string $key, array $with = []): string
    {
        return (string) __($key.(! self::used() && trans()->has($key.'_without_letters') ? '_without_letters' : ''), $with);
    }

    /** For REST: nobody is marked "by post" while letters are off – it would have no effect. */
    public static function markRule(): Closure
    {
        return function (string $attribute, mixed $value, Closure $fail): void {
            if (! self::used() && filter_var($value, FILTER_VALIDATE_BOOLEAN)) {
                $fail((string) __('letters.switch.off_api'));
            }
        };
    }

    /** Why the switch cannot be turned off now: letters that wait – to be printed, or in a mailing that is prepared –, or null. */
    public static function whyStays(): ?string
    {
        $waiting = OutgoingMail::query()->where('channel', 'post')->whereIn('status', ['print', 'held'])->count();

        return $waiting > 0 ? trans_choice('letters.switch.waiting', $waiting, ['count' => $waiting]) : null;
    }

    /** What switching off means for the people and organisations by post: from then on only an e-mail address reaches them. */
    public static function consequences(): string
    {
        $people = Person::query()->whereNull('anonymised_at')->where('postal_mail', true);
        $without = (clone $people)->whereDoesntHave('contactPoints', fn (Builder $q) => $q->where('type', 'email'))->count();

        return trim(__('letters.switch.off').' '.(($count = $people->count()) > 0 ? trans_choice('letters.switch.people', $count, ['count' => $count, 'without' => $without]) : ''));
    }

    /** Switches it, checked as whyStays(), with the old and the new value in the audit log; who is marked "by post" stays marked. */
    public static function set(bool $on, string $section): void
    {
        $before = self::used();
        if ($before && ! $on && ($why = self::whyStays()) !== null) {
            throw new RuntimeException($why);
        }
        Settings::set(self::SETTING, $on ? '1' : '0');
        if ($before !== $on) {
            Audit::record('settings.use_letters_changed', null, [self::SETTING => ['old' => $before, 'new' => $on]], ['section' => $section]);
        }
    }

    /**
     * At most this many letters in one PDF (F10): DomPDF on a web host has limits of time and memory. More are printed in
     * parts ("1–40", "41–80" …). 200 letters, most with an invoice, took 70 s and 140 MB (0.39.1: 40, about 8 s). Address
     * labels have their own limit (Labels::$perPdf). A property, so that tests can lower it.
     */
    public static int $perPdf = 40;

    /**
     * Package 20: the letters of one PDF, by the templates. When the template of the letters and those of the invoices share
     * their page settings, a letter and its invoices are one DomPDF document as before ($perPdf, 40 letters in about 10 s).
     * Otherwise every letter and every invoice is a document of its own: 40 such letters took 31 s, so a PDF then holds 3/8
     * of them (15); with a payment part at the bottom (made twice, 40 letters 50 s) a quarter (10).
     */
    public static function perPdf(): int
    {
        $html = new DocumentHtml;
        $letterTemplate = DocumentTemplates::for('letter');
        $letter = $html->signature($letterTemplate, DocumentContext::sample('letter'));
        $sample = DocumentContext::sample('invoice');
        // A header or footer with the date or the recipient differs between a letter and its invoice in real data, although
        // the samples share them (review of package 20).
        $same = $letter !== null && ! DocumentHtml::variesPerDocument($letterTemplate);
        $bottom = false;
        foreach (array_keys(array_filter(DocumentTemplates::PURPOSES, fn (string $kind) => $kind === 'invoice')) as $purpose) {
            $template = DocumentTemplates::for($purpose);
            $same = $same && ! DocumentHtml::variesPerDocument($template) && $html->signature($template, $sample) === $letter;
            $bottom = $bottom || array_intersect(array_column($template->blockList(), 'type'), Blocks::BOTTOM) !== [];
        }

        return max(1, match (true) {
            $same => self::$perPdf,
            $bottom => intdiv(self::$perPdf, 4),
            default => intdiv(self::$perPdf * 3, 8),
        });
    }

    /** The mail templates about invoices (IN06, DU01, PY04): their letters belong to the finance – the treasurer prints them. */
    public const FINANCE_TEMPLATES = ['invoice', 'payment_reminder', 'payment_overdue', 'payment_confirmation'];

    /**
     * Only the letters somebody may see (F2, 0.36): who sees the mailings sees every letter; who has only the finance sees
     * the letters about invoices and those to organisations (they get no others) – not the texts and addresses of mailings,
     * invitations and automations.
     *
     * @template TModel of Model
     *
     * @param  Builder<TModel>  $query
     * @return Builder<TModel>
     */
    public static function visible(Builder $query, bool $everything): Builder
    {
        return $everything ? $query : $query->where(fn (Builder $q) => $q->whereNotNull('organisation_id')
            ->orWhereIn('mail_template_id', MailTemplate::query()->whereIn('key', self::FINANCE_TEMPLATES)->select('id')));
    }

    /**
     * The letters waiting to be printed, the oldest first.
     *
     * @return Builder<OutgoingMail>
     */
    public static function waiting(): Builder
    {
        return OutgoingMail::query()->where('channel', 'post')->where('status', 'print')->orderBy('id');
    }

    /**
     * The address of a letter on the envelope, as it is now: name and lines, or null when there is none to print.
     *
     * @return array{name: string, lines: list<string>}|null
     */
    public static function address(OutgoingMail $mail): ?array
    {
        if ($mail->organisation_id !== null) {
            $organisation = $mail->relationLoaded('organisation') ? $mail->organisation : Organisation::query()->find($mail->organisation_id);

            return $organisation !== null ? self::ofOrganisation($organisation) : null;
        }
        $person = $mail->relationLoaded('person') ? $mail->person : Person::query()->find($mail->person_id);

        return $person !== null ? self::ofPerson($person) : null;
    }

    /**
     * A person's address for an envelope or a label: street, postal code and town, and the country in capitals when it is
     * not the country of the organisation (the country of its IBAN). Null without street and town.
     *
     * @return array{name: string, lines: list<string>}|null
     */
    public static function ofPerson(Person $person): ?array
    {
        if (! $person->hasAddress() || $person->getAttribute('anonymised_at') !== null) {
            return null;
        }
        $lines = [trim((string) $person->street), trim($person->postal_code.' '.$person->city)];
        $country = self::foreignCountry($person->country);
        if ($country !== null) {
            $lines[] = $country;
        }

        return ['name' => $person->fullName(), 'lines' => array_values(array_filter($lines, fn (string $l) => $l !== ''))];
    }

    /**
     * An organisation's address: "Attn." the contact person and the lines as entered. Null without an address.
     *
     * @return array{name: string, lines: list<string>}|null
     */
    public static function ofOrganisation(Organisation $organisation): ?array
    {
        if (! $organisation->hasAddress()) {
            return null;
        }

        return ['name' => $organisation->name, 'lines' => array_values(array_filter(explode("\n", $organisation->addressLines()), fn (string $l) => trim($l) !== ''))];
    }

    /** The name of a country in capitals for the last line, when it is not the country of the organisation. */
    private static function foreignCountry(?string $code): ?string
    {
        $code = strtoupper(trim((string) $code));
        $home = strtoupper(substr(str_replace(' ', '', (string) Settings::get('organisation_iban')), 0, 2));
        if ($code === '' || $home === '' || $code === $home) {
            return null;
        }
        $name = class_exists(\Locale::class) ? \Locale::getDisplayRegion('-'.$code, app()->getLocale()) : '';

        return mb_strtoupper($name !== '' && $name !== $code ? $name : $code);
    }

    /**
     * One PDF of the letters, in the order given; letters without an address are left out (they stay in the queue).
     *
     * @param  Collection<int, OutgoingMail>  $mails
     */
    public function pdf(Collection $mails): string
    {
        self::fits($mails->count());

        return app(DocumentRenderer::class)->pdf($this->documents($mails), (string) __('letters.title'));
    }

    /**
     * The HTML of the letters PDF (tests, checks).
     *
     * @param  Collection<int, OutgoingMail>  $mails
     */
    public function html(Collection $mails): string
    {
        return app(DocumentRenderer::class)->html($this->documents($mails), (string) __('letters.title'));
    }

    /**
     * Package 20: every letter with the template of letters, its invoices behind it with theirs (that of reminders when
     * the letter is a payment reminder).
     *
     * @param  Collection<int, OutgoingMail>  $mails
     * @return list<array{0: DocumentTemplate, 1: Context}>
     */
    private function documents(Collection $mails): array
    {
        $documents = [];
        $locale = app()->getLocale();
        $letterTemplate = DocumentTemplates::for('letter');
        foreach ($mails as $mail) {
            $address = self::address($mail);
            if ($address === null || ! $mail->isLetter()) {
                continue;
            }
            $invoices = [];
            $enclosures = [];
            $key = $mail->mail_template_id !== null ? MailTemplate::query()->whereKey($mail->mail_template_id)->value('key') : null;
            foreach ($mail->attachments ?? [] as $attachment) {
                if (isset($attachment['invoice_id'])) {
                    $invoice = Invoice::query()->with('lines', 'event', 'corrects')->find((int) $attachment['invoice_id']);
                    if ($invoice !== null) {
                        $paid = (bool) ($attachment['paid'] ?? false);
                        $invoices[] = [DocumentTemplates::forInvoice($invoice, is_string($key) ? $key : null), DocumentContext::invoice($invoice, $paid, $locale)];
                        $enclosures[] = app(InvoicePdf::class)->fileName($invoice, $paid);
                    }
                } elseif (isset($attachment['name']) || isset($attachment['file']) || isset($attachment['document_id']) || isset($attachment['form_response_id'])) {
                    $enclosures[] = (string) ($attachment['name'] ?? basename((string) ($attachment['file'] ?? __('letters.enclosure'))));
                }
            }
            $documents[] = [$letterTemplate, DocumentContext::letter($mail, $address, $mail->subject, self::printable($mail->html), $enclosures, $locale)];
            array_push($documents, ...$invoices);
        }
        if ($documents === []) {
            throw new RuntimeException((string) __('letters.nothing'));
        }

        return $documents;
    }

    /**
     * The parts of a number of letters or labels for one PDF each (F10): 1 => "1–200", 2 => "201–400" …
     *
     * @return array<int, string>
     */
    public static function parts(int $count, ?int $per = null): array
    {
        $per = max(1, $per ?? self::perPdf());
        $parts = [];
        for ($part = 1, $from = 1; $from <= $count; $part++, $from += $per) {
            $parts[$part] = $from.'–'.min($count, $from + $per - 1);
        }

        return $parts;
    }

    /**
     * One part of a list for one PDF (F10), counted from 1.
     *
     * @template TKey of array-key
     * @template TValue
     *
     * @param  Collection<TKey, TValue>  $items
     * @return Collection<int, TValue>
     */
    public static function part(Collection $items, int $part, ?int $per = null): Collection
    {
        $per = max(1, $per ?? self::perPdf());

        return $items->values()->slice((max(1, $part) - 1) * $per, $per)->values();
    }

    /** Refuses more than $perPdf letters (or $per labels) in one PDF (F10). */
    public static function fits(int $count, ?int $per = null): void
    {
        $per ??= self::perPdf();
        if ($count > $per) {
            throw new RuntimeException((string) __('letters.too_many', ['max' => $per]));
        }
    }

    /**
     * The body of a mail for paper: links are written out ("the portal (https://…)"); images from elsewhere, scripts,
     * styles, frames and links to files are left out, so that making the PDF loads nothing.
     */
    public static function printable(string $html): string
    {
        // Nothing is loaded for the PDF: no scripts, styles, frames or links to files, no images but embedded ones.
        $html = (string) preg_replace('#<(script|style|iframe|object)\b[^>]*>.*?</\1>#is', '', $html);
        $html = (string) preg_replace('#<(link|embed|base|meta)\b[^>]*>#i', '', $html);
        $html = (string) preg_replace('#<img\b(?![^>]*src="data:)[^>]*>#i', '', $html);
        $html = (string) preg_replace('#url\s*\([^)]*\)#i', 'none', $html);

        return (string) preg_replace_callback('#<a\b[^>]*href="([^"]+)"[^>]*>(.*?)</a>#is', function (array $m): string {
            $url = html_entity_decode($m[1]);
            $text = trim(strip_tags($m[2]));
            if (! preg_match('#^https?://#i', $url)) {
                return $m[2];
            }

            return $text === '' || $text === $url ? e($url) : $m[2].' ('.e($url).')';
        }, $html);
    }

    /**
     * Marks letters as printed (they leave "To print"; the mail log shows when and by whom). Returns the number marked.
     *
     * @param  array<int>  $ids
     */
    public function markPrinted(array $ids, ?Person $by): int
    {
        return DB::transaction(function () use ($ids, $by) {
            $count = OutgoingMail::query()->whereIn('id', $ids)->where('channel', 'post')->where('status', 'print')
                ->update(['status' => 'printed', 'printed_at' => now(), 'printed_by_id' => $by?->id, 'sent_at' => now(), 'updated_at' => now()]);
            if ($count > 0) {
                Audit::record('letters.printed', null, null, ['count' => $count]);
            }

            return $count;
        });
    }

    /**
     * Puts printed letters back into "To print" (printed by mistake, a paper jam). Returns the number.
     *
     * @param  array<int>  $ids
     */
    public function unmark(array $ids): int
    {
        return DB::transaction(function () use ($ids) {
            $count = OutgoingMail::query()->whereIn('id', $ids)->where('channel', 'post')->where('status', 'printed')
                ->update(['status' => 'print', 'printed_at' => null, 'printed_by_id' => null, 'sent_at' => null, 'updated_at' => now()]);
            if ($count > 0) {
                Audit::record('letters.unmarked', null, null, ['count' => $count]);
            }

            return $count;
        });
    }
}
