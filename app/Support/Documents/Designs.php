<?php

namespace App\Support\Documents;

/**
 * The designs a new template starts from. "invoice_girocode" and "letter_window_left" are the invoice and the
 * letter as Kasmin printed them before the templates could be edited (the standard templates of an update); the others are starting points.
 * Texts of a design (labels, the text of a letter) are written in the language of the installation when it is made – an
 * installation has one language, a template one text.
 */
final class Designs
{
    /** @var array<string, string> design => kind */
    public const array ALL = [
        'blank_invoice' => 'invoice',
        'invoice_girocode' => 'invoice',
        'invoice' => 'invoice',
        'invoice_swiss_qr' => 'invoice',
        'invoice_payslip_at' => 'invoice',
        'blank_letter' => 'letter',
        'letter_simple' => 'letter',
        'letter_window_left' => 'letter',
        'letter_window_right' => 'letter',
        'letter_window_right_sender_left' => 'letter',
    ];

    /** The designs of the standard templates (the fixed PDFs from before the templates could be edited). */
    public const array STANDARD = ['invoice' => 'invoice_girocode', 'letter' => 'letter_window_left'];

    /** @return array<string, string> design => its name, for a choice */
    public static function options(?string $kind = null): array
    {
        $options = [];
        foreach (self::ALL as $design => $of) {
            if ($kind === null || $kind === $of) {
                $options[$design] = (string) __('documents.designs.'.$design);
            }
        }

        return $options;
    }

    /**
     * The kind, page settings and blocks of a design.
     *
     * @return array{kind: string, page: array<string, mixed>, blocks: list<array{type: string, data: array<string, mixed>}>}
     */
    public static function make(string $design): array
    {
        $kind = self::ALL[$design] ?? 'invoice';
        $page = Page::DEFAULTS;
        $title = self::block('text', ['content' => '{{ invoice.title }} {{ invoice.number }}', 'style' => 'heading']);
        $invoice = [self::block('invoice_details'), self::block('invoice_lines')];
        $blocks = match ($design) {
            'invoice_girocode' => [self::block('letterhead'), self::block('address', ['sender_line' => false]), $title, ...$invoice, self::block('payment')],
            'invoice' => [self::block('letterhead'), self::block('address', ['sender_line' => false]), $title, ...$invoice, self::block('payment', ['girocode' => false])],
            // The payment part says how to pay: no payment text, so that the content fits above it (192 mm).
            'invoice_swiss_qr' => [self::block('letterhead', ['align' => 'left']), self::block('address', ['placement' => 'window_right']), self::block('spacer', ['height' => 36]), $title, ...$invoice,
                self::block('swiss_qr')],
            // Compact as a letter (letterhead and address beside each other, no payment text), so that the items fit above the slip.
            'invoice_payslip_at' => [
                self::block('letterhead', ['position' => 'fixed', 'x' => 115, 'y' => 22, 'box_width' => 75]),
                self::block('address', ['placement' => 'window_left']),
                self::block('spacer', ['height' => 66]),
                $title, ...$invoice, self::block('payslip_at'),
            ],
            'letter_simple' => [self::block('letterhead'), self::block('address', ['sender_line' => false]),
                self::block('text', ['content' => '{{ document.date }}', 'align' => 'right', 'space_after' => 8]), self::block('letter_body')],
            'letter_window_left' => [
                self::block('letterhead', ['position' => 'fixed', 'x' => 115, 'y' => 22, 'box_width' => 75]),
                self::block('address', ['placement' => 'window_left']),
                self::block('details', ['position' => 'fixed', 'x' => 125, 'y' => 50, 'box_width' => 65, 'rows' => [['label' => (string) __('letters.date'), 'value' => '{{ document.date }}']]]),
                self::block('spacer', ['height' => 76]),
                self::block('letter_body'),
            ],
            'letter_window_right' => [
                self::block('letterhead', ['align' => 'left']),
                self::block('address', ['placement' => 'window_right']),
                self::block('details', ['position' => 'fixed', 'x' => 20, 'y' => 75, 'box_width' => 70, 'rows' => [['label' => (string) __('letters.date'), 'value' => '{{ document.date }}']]]),
                self::block('spacer', ['height' => 76]),
                self::block('letter_body'),
            ],
            'letter_window_right_sender_left' => [
                self::block('letterhead', ['position' => 'fixed', 'x' => 20, 'y' => 45, 'box_width' => 75, 'align' => 'left']),
                self::block('address', ['placement' => 'window_right', 'sender_line' => false]),
                self::block('details', ['position' => 'fixed', 'x' => 20, 'y' => 82, 'box_width' => 75, 'rows' => [['label' => (string) __('letters.date'), 'value' => '{{ document.date }}']]]),
                self::block('spacer', ['height' => 76]),
                self::block('letter_body'),
            ],
            default => [],
        };
        if (in_array($design, ['letter_window_left', 'letter_window_right', 'letter_window_right_sender_left'], true)) {
            $page['fold_marks'] = true;
        }

        return ['kind' => $kind, 'page' => $page, 'blocks' => Blocks::normalise($blocks, $kind)];
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array{type: string, data: array<string, mixed>}
     */
    private static function block(string $type, array $data = []): array
    {
        return ['type' => $type, 'data' => $data + Blocks::defaults($type)];
    }
}
