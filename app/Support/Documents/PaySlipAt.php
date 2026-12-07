<?php

namespace App\Support\Documents;

use App\Models\Invoice;
use App\Support\Finance\Iban;

/**
 * Package 20: the Austrian payment slip ("Zahlungsanweisung"). Kasmin does not print the form – it prints only its content
 * (recipient, IBAN, BIC, amount, payment reference or purpose) into the fields of slips that are already printed (sheets of
 * A4 with the slip at the bottom, as printers and banks sell them). The fields of the slip lie on a grid of a typewriter:
 * 10 characters per inch (2.54 mm) and 6 lines per inch (4.233 mm); every character is placed on its own position of the
 * grid, as the boxes of the slip expect.
 *
 *   ┌──────────────┬──────────────────────────────────────────────┐  ← form_top (mm from the top of the paper)
 *   │ receipt      │ payment order                                │
 *   │ (receipt_x)  │ (right_x)   row 1  recipient                 │  ↓ grid_top, then one row = line_pitch
 *   │              │             row 4  IBAN                      │
 *   │              │             row 7  BIC            amount     │
 *   │              │             row 10 payment reference         │
 *   └──────────────┴──────────────────────────────────────────────┘
 *
 * The positions are start values: slips of different printers differ by a few millimetres and every printer feeds paper a
 * little differently, so the editor lets them be moved as a whole (offset_x/offset_y) and field by field (row, column).
 * A test print on plain paper held against a slip shows the difference.
 */
final class PaySlipAt
{
    /** @var array<string, array{row: int, col: int, max: int, part: string}> field => its place on the grid of its part */
    public const array FIELDS = [
        'recipient' => ['row' => 1, 'col' => 0, 'max' => 54, 'part' => 'right'],
        'iban' => ['row' => 4, 'col' => 0, 'max' => 34, 'part' => 'right'],
        'bic' => ['row' => 7, 'col' => 0, 'max' => 11, 'part' => 'right'],
        'amount' => ['row' => 7, 'col' => 30, 'max' => 14, 'part' => 'right'],
        'reference' => ['row' => 10, 'col' => 0, 'max' => 35, 'part' => 'right'],
        'purpose' => ['row' => 12, 'col' => 0, 'max' => 54, 'part' => 'right'],
        'receipt_recipient' => ['row' => 1, 'col' => 0, 'max' => 21, 'part' => 'receipt'],
        'receipt_iban' => ['row' => 4, 'col' => 0, 'max' => 21, 'part' => 'receipt'],
        'receipt_amount' => ['row' => 7, 'col' => 0, 'max' => 14, 'part' => 'receipt'],
        'receipt_reference' => ['row' => 10, 'col' => 0, 'max' => 21, 'part' => 'receipt'],
    ];

    /** The settings of the block with their start values (mm unless said otherwise). */
    public const array DEFAULTS = [
        'form_top' => 192, 'right_x' => 66, 'receipt_x' => 6, 'grid_top' => 13, 'offset_x' => 0, 'offset_y' => 0,
        'char_pitch' => 2.54, 'line_pitch' => 4.233, 'font_size' => 10, 'amount' => true, 'receipt' => true, 'purpose' => 'reference',
        'fields' => [],
    ];

    /**
     * The rows and columns of the fields as stored: only known fields, whole numbers in the grid.
     *
     * @return array<string, array{row: int, col: int}>
     */
    public static function fields(mixed $value): array
    {
        $fields = [];
        foreach (self::FIELDS as $name => $field) {
            $given = is_array($value) && is_array($value[$name] ?? null) ? $value[$name] : [];
            $fields[$name] = [
                'row' => max(0, min(30, is_numeric($given['row'] ?? null) ? (int) $given['row'] : $field['row'])),
                'col' => max(0, min(60, is_numeric($given['col'] ?? null) ? (int) $given['col'] : $field['col'])),
            ];
        }

        return $fields;
    }

    /**
     * The texts of the fields for an invoice: the payment reference (RF…) goes into "Zahlungsreferenz"; the purpose stays
     * empty then (a slip has either). With "number", the invoice number is the purpose instead.
     *
     * @param  array{name: string, iban: string, bic: string}  $org
     * @param  array<string, mixed>  $data
     * @return array<string, string>
     */
    public static function values(Invoice $invoice, array $org, array $data): array
    {
        $amount = Data::flag($data, 'amount') ? number_format($invoice->openCents() / 100, 2, ',', '') : '';
        $byNumber = ($data['purpose'] ?? 'reference') === 'number' || (string) $invoice->reference === '';
        $reference = $byNumber ? '' : (string) $invoice->reference;
        $purpose = $byNumber ? trim(__('finance.invoice').' '.$invoice->number) : '';
        $iban = Iban::normalise($org['iban']);

        return [
            'recipient' => $org['name'], 'iban' => trim(chunk_split($iban, 4, ' ')), 'bic' => $org['bic'], 'amount' => $amount,
            'reference' => $reference, 'purpose' => $purpose,
            'receipt_recipient' => $org['name'], 'receipt_iban' => $iban, 'receipt_amount' => $amount, 'receipt_reference' => $reference !== '' ? $reference : $purpose,
        ];
    }

    /**
     * Every character with its place on the paper (mm from the left and top edge of the page): the amount is set flush right
     * in its field, everything else from the left.
     *
     * @param  array<string, mixed>  $data  the normalised settings of the block
     * @param  array<string, string>  $values
     * @return list<array{x: float, y: float, char: string}>
     */
    public static function characters(array $data, array $values): array
    {
        $fields = self::fields($data['fields'] ?? []);
        $pitch = Data::num($data, 'char_pitch');
        $chars = [];
        foreach (self::FIELDS as $name => $field) {
            if ($field['part'] === 'receipt' && ! Data::flag($data, 'receipt')) {
                continue;
            }
            $text = mb_substr(trim($values[$name] ?? ''), 0, $field['max']);
            if ($text === '') {
                continue;
            }
            $left = Data::num($data, $field['part'] === 'receipt' ? 'receipt_x' : 'right_x') + Data::num($data, 'offset_x');
            $top = Data::num($data, 'form_top') + Data::num($data, 'grid_top') + Data::num($data, 'offset_y') + $fields[$name]['row'] * Data::num($data, 'line_pitch');
            $col = $fields[$name]['col'];
            if (in_array($name, ['amount', 'receipt_amount'], true)) {
                $col = max(0, $col + $field['max'] - mb_strlen($text)); // flush right in its boxes
            }
            foreach (mb_str_split($text) as $i => $char) {
                if ($char !== ' ') {
                    $chars[] = ['x' => round($left + ($col + $i) * $pitch, 2), 'y' => round($top, 2), 'char' => $char];
                }
            }
        }

        return $chars;
    }
}
