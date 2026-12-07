<?php

namespace App\Support\Documents;

use App\Models\DocumentTemplate;
use App\Models\Invoice;
use App\Support\Finance\InvoicePdf;
use App\Support\Finance\Invoices;
use App\Support\Language;
use App\Support\Settings;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use RuntimeException;

/**
 * Package 20: which template is used for what, the standard templates, and what a template still needs (IBAN, currency,
 * the address for a Swiss QR-bill) – shown in the editor.
 *
 * The purposes and their settings: "invoice" (every invoice without a template of its own), "membership" (membership
 * fees), "event" (invoices of events), "reminder" (the invoice attached to a payment reminder), "credit_note" and
 * "letter" (letters of "To print"). An empty setting falls back to "invoice"; without any template (a template deleted
 * outside Kasmin, a database of a test) the standard design is used, never nothing.
 */
final class DocumentTemplates
{
    /** @var array<string, string> purpose => kind of template */
    public const array PURPOSES = ['invoice' => 'invoice', 'membership' => 'invoice', 'event' => 'invoice', 'reminder' => 'invoice', 'credit_note' => 'invoice', 'letter' => 'letter'];

    /** The longest name of a template (the column). */
    public const int NAME_MAX = 120;

    /** The mail templates whose invoice is a reminder. */
    public const array REMINDER_MAILS = ['payment_reminder', 'payment_overdue'];

    public static function setting(string $purpose): string
    {
        return 'document_template_'.$purpose;
    }

    /** The template of a purpose (with the fallbacks above). */
    public static function for(string $purpose): DocumentTemplate
    {
        $kind = self::PURPOSES[$purpose] ?? 'invoice';
        foreach (array_unique([$purpose, $kind === 'letter' ? 'letter' : 'invoice']) as $candidate) {
            $id = (int) Settings::get(self::setting($candidate));
            $template = $id > 0 ? DocumentTemplate::query()->whereKey($id)->where('kind', $kind)->first() : null;
            if ($template !== null) {
                return $template;
            }
        }

        return self::standard($kind);
    }

    /** The template of an invoice: a reminder, a credit note, a membership fee or an invoice of an event – else "invoice". */
    public static function forInvoice(Invoice $invoice, ?string $mailTemplate = null): DocumentTemplate
    {
        $purposes = [];
        if ($mailTemplate !== null && in_array($mailTemplate, self::REMINDER_MAILS, true)) {
            $purposes[] = 'reminder';
        }
        $purposes[] = match (true) {
            $invoice->type === 'credit_note' => 'credit_note',
            $invoice->exists && Invoices::isMembershipFee($invoice) => 'membership',
            $invoice->event_id !== null => 'event',
            default => 'invoice',
        };
        foreach ($purposes as $purpose) {
            $id = (int) Settings::get(self::setting($purpose));
            $template = $id > 0 ? DocumentTemplate::query()->whereKey($id)->where('kind', 'invoice')->first() : null;
            if ($template !== null) {
                return $template;
            }
        }

        return self::for('invoice');
    }

    /** The standard design of a kind as an unsaved template (the fallback). */
    public static function standard(string $kind): DocumentTemplate
    {
        $design = Designs::STANDARD[$kind] ?? Designs::STANDARD['invoice'];
        $made = Designs::make($design);

        return new DocumentTemplate(['name' => (string) __('documents.standard_names.'.$made['kind']), 'kind' => $made['kind'], 'design' => $design, 'page' => $made['page'], 'blocks' => $made['blocks']]);
    }

    /**
     * The standard templates of an installation (the invoice and the letter as Kasmin printed them before package 20), made
     * once by the migration and by the installation, in the language of the installation; the settings "invoice" and
     * "letter" point to them. Untouched ones (never saved by a person) are made again in the language now in use – the
     * migration runs before the installer knows the language.
     */
    public static function installStandard(): void
    {
        if (! Schema::hasTable('document_templates')) {
            return;
        }
        $previous = app()->getLocale();
        app()->setLocale(Language::current());
        try {
            DB::transaction(fn () => self::makeStandard());
        } finally {
            app()->setLocale($previous);
        }
    }

    private static function makeStandard(): void
    {
        foreach (Designs::STANDARD as $kind => $design) {
            $made = Designs::make($design);
            $name = (string) __('documents.standard_names.'.$kind);
            $id = (int) Settings::get(self::setting($kind));
            $template = $id > 0 ? DocumentTemplate::query()->whereKey($id)->lockForUpdate()->first() : null;
            if ($template === null) {
                $template = DocumentTemplate::query()->create(['name' => self::freeName($name), 'kind' => $kind, 'design' => $design, 'page' => $made['page'], 'blocks' => $made['blocks']]);
                Settings::set(self::setting($kind), (string) $template->id);
            } elseif ($template->edited_at === null && $template->design === $design) {
                $template->fill(['name' => self::freeName($name, $template->id), 'page' => $made['page'], 'blocks' => $made['blocks']])->save();
            }
        }
    }

    /** A new template from a design. */
    public static function create(string $name, string $design, ?int $by = null): DocumentTemplate
    {
        if (! isset(Designs::ALL[$design])) {
            throw new RuntimeException('Unknown design.');
        }
        $made = Designs::make($design);

        return DocumentTemplate::query()->create(['name' => trim($name), 'kind' => $made['kind'], 'design' => $design, 'page' => $made['page'], 'blocks' => $made['blocks'],
            'edited_at' => now(), 'created_by_id' => $by]);
    }

    /** A copy of a template under a new name. */
    public static function duplicate(DocumentTemplate $template, ?int $by = null): DocumentTemplate
    {
        $suffix = ' ('.__('documents.copy').')';

        return DocumentTemplate::query()->create(['name' => self::freeName(mb_substr($template->name, 0, self::NAME_MAX - mb_strlen($suffix)).$suffix), 'kind' => $template->kind, 'design' => $template->design,
            'page' => $template->page, 'blocks' => $template->blocks, 'edited_at' => now(), 'created_by_id' => $by]);
    }

    /** @return list<string> the purposes a template is set for (it cannot be deleted while it is) */
    public static function usedFor(DocumentTemplate $template): array
    {
        $purposes = [];
        foreach (array_keys(self::PURPOSES) as $purpose) {
            if ((int) Settings::get(self::setting($purpose)) === $template->id) {
                $purposes[] = $purpose;
            }
        }

        return $purposes;
    }

    /** Deletes a template that is not in use. */
    public static function delete(DocumentTemplate $template): void
    {
        if (self::usedFor($template) !== []) {
            throw new RuntimeException((string) __('documents.in_use', ['purposes' => implode(', ', array_map(fn (string $p) => __('documents.purposes.'.$p), self::usedFor($template)))]));
        }
        $template->delete();
    }

    /**
     * What the template needs or should say, for the editor: "error" (it cannot be printed as wished), "warning" (it can,
     * but read this first) and "info". Checks the texts against sample data and the settings the blocks rely on.
     *
     * @param  array<string, mixed>|null  $page  unsaved page settings (the editor), else those of the template
     * @param  mixed  $blocks  unsaved blocks (the editor), else those of the template
     * @return list<array{level: string, message: string}>
     */
    public static function problems(DocumentTemplate $template, ?array $page = null, mixed $blocks = null): array
    {
        $kind = $template->kind;
        $blocks = Blocks::normalise($blocks ?? $template->blocks, $kind);
        $page = Page::normalise($page ?? $template->page);
        $org = InvoicePdf::organisation();
        $vars = DocumentContext::sample($kind)['vars'];
        $problems = [];
        $add = function (string $level, string $message) use (&$problems): void {
            $problems[] = ['level' => $level, 'message' => $message];
        };
        foreach (['header_text' => $page['header'], 'footer_text' => $page['footer']] as $key => $on) {
            if ($on) {
                foreach (DocumentText::problems($page[$key], $vars) as $problem) {
                    $add('error', __('documents.page.'.$key).': '.$problem);
                }
            }
        }
        $types = array_column($blocks, 'type');
        foreach ($blocks as $i => $block) {
            $data = $block['data'];
            $label = ($i + 1).'. '.__('documents.blocks.'.$block['type']);
            $texts = match ($block['type']) {
                'text' => [Data::str($data, 'content')],
                'address' => [Data::str($data, 'sender_text')],
                'details' => array_merge([], ...array_map(fn (array $row) => [$row['label'], $row['value']], Data::rows($data))),
                default => [],
            };
            foreach ($texts as $text) {
                foreach (DocumentText::problems($text, $vars) as $problem) {
                    $add('error', $label.': '.$problem);
                }
            }
            $logo = Data::str($data, 'source') === 'logo';
            if ($block['type'] === 'image' && ($logo ? Images::logo() === null : Images::dataUri(is_string($data['file'] ?? null) ? $data['file'] : null) === null)) {
                $add('error', $label.': '.__($logo ? 'documents.problems.no_logo' : 'documents.problems.no_image'));
            }
            if ($block['type'] === 'letterhead' && Data::flag($data, 'logo') && Images::logo() === null) {
                $add('warning', $label.': '.__('documents.problems.no_logo'));
            }
        }
        if (count(array_intersect($types, Blocks::BOTTOM)) > 1) {
            $add('error', (string) __('documents.problems.one_bottom'));
        }
        $epc = in_array('girocode', $types, true) || collect($blocks)->contains(fn (array $b) => $b['type'] === 'payment' && Data::flag($b['data'], 'girocode'));
        if ($epc) {
            $add($org['iban'] === '' ? 'error' : 'info', (string) __($org['iban'] === '' ? 'documents.problems.iban_missing' : 'documents.problems.girocode_euro'));
        }
        if (in_array('swiss_qr', $types, true)) {
            foreach (SwissQr::settingProblems($org) as $problem) {
                $add('error', $problem);
            }
            $add('info', (string) __(SwissQr::isQrIban($org['iban']) ? 'documents.problems.swiss_qr_iban' : 'documents.problems.swiss_scor'));
            if (in_array('girocode', $types, true) || $epc) {
                $add('warning', (string) __('documents.problems.two_codes'));
            }
        }
        if (in_array('payslip_at', $types, true)) {
            $add('warning', (string) __('documents.payslip_warning'));
            if ($org['iban'] === '') {
                $add('error', (string) __('documents.problems.iban_missing'));
            }
        }
        if ($page['footer'] && array_intersect($types, Blocks::BOTTOM) !== []) {
            $add('info', (string) __('documents.problems.footer_covered'));
        }

        return $problems;
    }

    /** A name not used by another template ("Invoice", "Invoice (2)" …), not longer than the column (review of package 20). */
    private static function freeName(string $name, ?int $except = null): string
    {
        $candidate = mb_substr($name, 0, self::NAME_MAX);
        for ($n = 2; DocumentTemplate::query()->where('name', $candidate)->when($except !== null, fn ($q) => $q->whereKeyNot($except))->exists(); $n++) {
            $candidate = mb_substr($name, 0, self::NAME_MAX - mb_strlen(' ('.$n.')')).' ('.$n.')';
        }

        return $candidate;
    }
}
