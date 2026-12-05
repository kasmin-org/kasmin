<?php

namespace App\Support\Mail;

use App\Models\Group;
use App\Models\OutgoingMail;
use App\Models\Person;
use App\Support\Audit\Audit;
use App\Support\People\GroupMembers;
use App\Support\People\Guardianships;
use Barryvdh\DomPDF\Facade\Pdf;
use Illuminate\Support\Collection;
use RuntimeException;

/**
 * Address labels (V10, 0.37): name and address of chosen people, of the members of a group or of the letters to print, on
 * A4 sheets of common labels without margins. A sheet that was used in part goes on from a start label. People without
 * an address are left out and counted.
 */
class Labels
{
    /** At most this many labels in one PDF (F10); more in parts. Labels are light: 200 take about 1 s. */
    public static int $perPdf = 200;

    /**
     * The sheets: columns × rows of labels of width × height in mm, the sheet's margin at the top (what is left of 297 mm).
     *
     * @var array<string, array{columns: int, rows: int, width: float, height: float, top: float}>
     */
    public const LAYOUTS = [
        '3x8' => ['columns' => 3, 'rows' => 8, 'width' => 70.0, 'height' => 37.0, 'top' => 0.5],
        '3x7' => ['columns' => 3, 'rows' => 7, 'width' => 70.0, 'height' => 42.3, 'top' => 0.4],
        '2x8' => ['columns' => 2, 'rows' => 8, 'width' => 105.0, 'height' => 37.0, 'top' => 0.5],
        '2x7' => ['columns' => 2, 'rows' => 7, 'width' => 105.0, 'height' => 42.3, 'top' => 0.4],
    ];

    /**
     * How many labels a sheet of the layout has.
     *
     * @return positive-int
     */
    public static function perSheet(string $layout): int
    {
        $sheet = self::LAYOUTS[$layout] ?? self::LAYOUTS['3x8'];

        return max(1, $sheet['columns'] * $sheet['rows']);
    }

    /** @return array<string, string> the layouts by name for a choice: "3 × 8 (70 × 37 mm, 24 per sheet)" */
    public static function options(): array
    {
        $options = [];
        foreach (self::LAYOUTS as $key => $l) {
            $options[$key] = (string) __('letters.labels.layout', ['columns' => $l['columns'], 'rows' => $l['rows'], 'width' => self::mm($l['width']),
                'height' => self::mm($l['height']), 'count' => $l['columns'] * $l['rows']]);
        }

        return $options;
    }

    private static function mm(float $value): string
    {
        return rtrim(rtrim(number_format($value, 1, app()->getLocale() === 'de' ? ',' : '.', ''), '0'), ',.');
    }

    /**
     * The addresses of people, in the order given; who has no address is counted in "missing".
     *
     * @param  iterable<Person>  $people
     * @return array{addresses: list<array{name: string, lines: list<string>}>, missing: int}
     */
    public static function ofPeople(iterable $people): array
    {
        $addresses = [];
        $missing = 0;
        foreach ($people as $person) {
            $address = Letters::ofPerson($person);
            $address === null ? $missing++ : $addresses[] = $address;
        }

        return ['addresses' => $addresses, 'missing' => $missing];
    }

    /**
     * Review 0.36, B3: one label per address, chosen when the labels are made ("Merge address labels – one per address"). A
     * child with a legal guardian gets no label of its own: the label goes to its legal guardian (who gets the letters of the
     * child). People at the same address share one label with all their names ("Alex Ash and Sam Birch"); the order is the
     * one of the first person of each address. Who has no address (also through its legal guardian) is counted in "missing".
     *
     * @param  iterable<Person>  $people
     * @return array{addresses: list<array{name: string, lines: list<string>}>, missing: int}
     */
    public static function perAddress(iterable $people): array
    {
        /** @var array<string, array{names: list<string>, lines: list<string>}> $byAddress */
        $byAddress = [];
        $seen = [];
        $missing = 0;
        foreach ($people as $person) {
            $recipient = Guardianships::guardianOf($person) ?? $person;
            if (isset($seen[$recipient->id])) {
                continue;
            }
            $seen[$recipient->id] = true;
            $address = Letters::ofPerson($recipient);
            if ($address === null) {
                $missing++;

                continue;
            }
            $key = mb_strtolower((string) preg_replace('/\s+/u', ' ', implode('|', $address['lines'])));
            $byAddress[$key] ??= ['names' => [], 'lines' => $address['lines']];
            if (! in_array($address['name'], $byAddress[$key]['names'], true)) {
                $byAddress[$key]['names'][] = $address['name'];
            }
        }
        $addresses = [];
        foreach ($byAddress as $label) {
            $last = array_pop($label['names']);
            $name = $label['names'] === [] ? (string) $last : implode(', ', $label['names']).' '.__('letters.labels.and').' '.$last;
            $addresses[] = ['name' => $name, 'lines' => $label['lines']];
        }

        return ['addresses' => $addresses, 'missing' => $missing];
    }

    /**
     * The labels of people: one per person, or one per address with $merge (B3).
     *
     * @param  iterable<Person>  $people
     * @return array{addresses: list<array{name: string, lines: list<string>}>, missing: int}
     */
    public static function forPeople(iterable $people, bool $merge): array
    {
        return $merge ? self::perAddress($people) : self::ofPeople($people);
    }

    /**
     * The members of a group (with its subgroups) by last and first name.
     *
     * @return Collection<int, Person>
     */
    public static function membersOf(Group $group): Collection
    {
        $members = app(GroupMembers::class);
        $members->update($group);

        return Person::query()->whereIn('id', $members->withSubgroups($group))->whereNull('anonymised_at')->orderBy('last_name')->orderBy('first_name')->get();
    }

    /**
     * The addresses of letters, as they are printed now.
     *
     * @param  iterable<OutgoingMail>  $mails
     * @return array{addresses: list<array{name: string, lines: list<string>}>, missing: int}
     */
    public static function ofLetters(iterable $mails): array
    {
        $addresses = [];
        $missing = 0;
        foreach ($mails as $mail) {
            $address = Letters::address($mail);
            $address === null ? $missing++ : $addresses[] = $address;
        }

        return ['addresses' => $addresses, 'missing' => $missing];
    }

    /**
     * The PDF: the labels from $start (1 = the top left label of the first sheet) on, row by row.
     *
     * @param  list<array{name: string, lines: list<string>}>  $addresses
     */
    public function pdf(array $addresses, string $layout = '3x8', int $start = 1, string $about = ''): string
    {
        $pdf = $this->render($addresses, $layout, $start);
        Audit::record('labels.printed', null, null, ['count' => count($addresses), 'layout' => $layout, 'about' => $about]);

        return $pdf;
    }

    /**
     * The PDF without an entry in the audit log: one block of a print job in the background (0.46), which notes the labels
     * once when the whole file is done.
     *
     * @param  list<array{name: string, lines: list<string>}>  $addresses
     */
    public function render(array $addresses, string $layout = '3x8', int $start = 1): string
    {
        $sheet = self::LAYOUTS[$layout] ?? throw new RuntimeException('Unknown layout of labels.');
        if ($addresses === []) {
            throw new RuntimeException((string) __('letters.labels.none'));
        }
        Letters::fits(count($addresses), self::$perPdf); // F10
        $perPage = self::perSheet($layout);
        $cells = [...array_fill(0, max(0, min($start, $perPage) - 1), null), ...$addresses];

        return Pdf::loadView('pdf.labels', ['pages' => array_chunk($cells, $perPage), 'sheet' => $sheet, 'left' => (210 - $sheet['columns'] * $sheet['width']) / 2])
            ->setPaper('a4')->output();
    }
}
