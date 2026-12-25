<?php

namespace App\Support\Finance;

use App\Models\ArchivedInvoice;
use App\Models\Invoice;
use App\Models\MembershipType;
use App\Models\Organisation;
use App\Models\Person;
use App\Support\Accounting\DocumentBookings;
use App\Support\Audit\Audit;
use App\Support\Files\StoredFiles;
use App\Support\LocalTime;
use App\Support\Settings;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use RuntimeException;
use Throwable;

/**
 * Open invoices taken over from the system used before ("opening invoices"), so that Kasmin treats them like its own
 * afterwards: listed as open with their old number in the list of invoices and the portal, matched by the bank import by that
 * number, reminded and dunned by their old due date, paid in parts. The admin interface ("Take over open invoice"), REST and MCP
 * call this one class.
 *
 * - Number, date and due date are the old ones, exactly as given; Kasmin's own number range is neither used nor advanced (its
 *   numbering skips a number that is taken, Invoices::takeNumber()). A number an invoice or the invoice archive has already is
 *   refused.
 * - What was paid in the old system already is given as paid_cents: open is the total minus that; an invoice with nothing open
 *   belongs into the invoice archive.
 * - No mail, no PDF mail, no webhook: the payer knows the invoice. The PDF of the old system can be kept with it (in the folder
 *   of the invoice archive, which keeps the old PDFs the same way).
 * - It books no income. Its open amount belongs to the receivables of the opening: with the accounting switched on it is added
 *   to the opening as a receivable of the payer against the general fund (Opening::includeInvoice()) – on the start day while the
 *   first period is open, so the opening balance sheet stays balanced; in "only invoices" it comes along when the accounting
 *   is switched on. A payment then books bank to receivables; the income statement never counts it. As every invoice from before
 *   the start, its payment is income of the year the money comes in in the cash-basis report (on the income account of its lines).
 * - A line can name the membership fee of a year (membership_type_id and year): the fee runs then count that year as invoiced
 *   for the person of the line and do not invoice it again.
 */
class OpeningInvoices
{
    /** The largest PDF of the old system that is kept (as in the import of the invoice archive). */
    public const int MAX_PDF_BYTES = 20 * 1048576;

    public function __construct(private readonly Invoices $invoices, private readonly DocumentBookings $bookings) {}

    /**
     * Takes one open invoice over.
     *
     * @param  array{number: string, issued_on: string, due_on?: string|null, paid_cents?: int|null, lines: list<array{description: string, amount_cents: int, person_id?: int|null, membership_type_id?: int|null, year?: int|null, revenue_account_id?: int|null, cost_center_id?: int|null}>}  $data
     * @param  string|null  $pdf  the PDF of the old system (its bytes), optional
     *
     * @throws ValidationException
     */
    public function takeOver(Person|Organisation $payer, array $data, ?string $pdf = null): Invoice
    {
        $number = trim($data['number']);
        $issuedOn = self::date($data['issued_on'], 'issued_on');
        $dueOn = ($data['due_on'] ?? null) !== null && $data['due_on'] !== '' ? self::date($data['due_on'], 'due_on') : $issuedOn->copy()->addDays(Settings::int('invoice_due_days'));
        $paid = max(0, $data['paid_cents'] ?? 0);
        $this->check($number, $issuedOn, $dueOn, $pdf);
        $lines = $this->lines($payer, $data['lines']);
        $total = array_sum(array_column($lines, 'amount_cents'));
        if ($paid >= $total) {
            throw ValidationException::withMessages(['paid' => [(string) __('finance.opening.nothing_open')]]);
        }
        $path = $pdf !== null ? ArchivedInvoice::DIRECTORY.'/'.Str::uuid().'.pdf' : null;
        if ($path !== null) {
            Storage::disk('local')->put($path, $pdf);
        }
        try {
            $invoice = DB::transaction(function () use ($payer, $number, $issuedOn, $dueOn, $paid, $lines, $total, $path) {
                if (Invoice::query()->where('number', $number)->lockForUpdate()->exists() || ArchivedInvoice::query()->where('number', $number)->exists()) {
                    throw ValidationException::withMessages(['number' => [(string) __('finance.opening.number_taken', ['number' => $number])]]);
                }
                $address = $payer instanceof Person ? $payer->addressLines() : '';
                $recipient = $payer instanceof Organisation ? $this->invoices->customer($payer) : [
                    'payer_id' => $payer->id, 'payer_name' => $payer->fullName(), 'payer_address' => $address !== '' ? $address : null,
                ];
                $invoice = Invoice::query()->create($recipient + [
                    'created_by_id' => auth()->id(), 'total_cents' => $total, 'installment_key' => self::feeKey($lines),
                ]);
                foreach ($lines as $sort => $line) {
                    $invoice->lines()->create($line + ['discount_cents' => 0, 'sort' => $sort]);
                }
                // Issued as it was in the old system: its number, its days, what was paid there.
                $invoice->forceFill([
                    'number' => $number, 'reference' => Invoices::creditorReference($number), 'issued_on' => $issuedOn->toDateString(), 'due_on' => $dueOn->toDateString(),
                    'status' => $paid > 0 ? 'partially_paid' : 'issued', 'opening' => true, 'opening_paid_cents' => $paid, 'paid_cents' => $paid, 'original_pdf_path' => $path,
                ])->save();
                Audit::record('invoice.taken_over', $invoice, null, ['number' => $number, 'total_cents' => $total, 'paid_cents' => $paid]);
                $this->bookings->invoiceTakenOver($invoice);

                return $invoice;
            });
        } catch (Throwable $e) {
            if ($path !== null) {
                StoredFiles::delete($path, ArchivedInvoice::DIRECTORY);
            }
            if ($e instanceof UniqueConstraintViolationException) {
                throw ValidationException::withMessages(['number' => [(string) __('finance.opening.number_taken', ['number' => $number])]]);
            }
            throw $e;
        }

        return $invoice->refresh();
    }

    /**
     * "membership-2026" when every line is the membership fee of that one year: the invoice counts as an invoice of membership
     * fees (waiving the fee on cancelling it, ending a membership on non-payment), as one of the fee runs.
     *
     * @param  list<array{description: string, amount_cents: int, person_id?: int|null, membership_type_id?: int|null, period?: int|null}>  $lines
     */
    private static function feeKey(array $lines): ?string
    {
        $years = [];
        foreach ($lines as $line) {
            if (($line['membership_type_id'] ?? null) === null || ($line['period'] ?? null) === null) {
                return null;
            }
            $years[$line['period']] = true;
        }

        return count($years) === 1 ? 'membership-'.array_key_first($years) : null;
    }

    /** @throws ValidationException */
    private function check(string $number, Carbon $issuedOn, Carbon $dueOn, ?string $pdf): void
    {
        if ($number === '' || mb_strlen($number) > 60) {
            throw ValidationException::withMessages(['number' => [(string) __('finance.opening.number_required')]]);
        }
        if ($issuedOn->gt(LocalTime::today())) {
            throw ValidationException::withMessages(['issued_on' => [(string) __('finance.opening.issued_in_future')]]);
        }
        if ($dueOn->lt($issuedOn)) {
            throw ValidationException::withMessages(['due_on' => [(string) __('finance.opening.due_before_issued')]]);
        }
        if ($pdf !== null && (! str_starts_with($pdf, '%PDF') || strlen($pdf) > self::MAX_PDF_BYTES)) {
            throw ValidationException::withMessages(['pdf' => [(string) __('finance.opening.not_a_pdf')]]);
        }
    }

    /**
     * The lines as they are stored: a description and an amount; booked (for the cash-basis report) on the income account and
     * cost centre given, by default "Other income" and the standard cost centre – a line of the membership fee of a year on
     * the account of its membership type.
     *
     * @param  list<array{description: string, amount_cents: int, person_id?: int|null, membership_type_id?: int|null, year?: int|null, revenue_account_id?: int|null, cost_center_id?: int|null}>  $lines
     * @return list<array{description: string, amount_cents: int, person_id?: int|null, membership_type_id?: int|null, period?: int|null, period_starts_on?: string, period_ends_on?: string, revenue_account_id?: int|null, cost_center_id?: int|null}>
     *
     * @throws ValidationException
     */
    private function lines(Person|Organisation $payer, array $lines): array
    {
        if ($lines === [] || count($lines) > 50) {
            throw ValidationException::withMessages(['lines' => [(string) __('finance.opening.lines_required')]]);
        }
        $result = [];
        foreach ($lines as $i => $line) {
            $description = trim($line['description']);
            if ($description === '' || mb_strlen($description) > 250 || $line['amount_cents'] <= 0) {
                throw ValidationException::withMessages(["lines.{$i}" => [(string) __('finance.opening.line_invalid')]]);
            }
            $person = $line['person_id'] ?? ($payer instanceof Person ? $payer->id : null);
            $type = $line['membership_type_id'] ?? null;
            $year = $line['year'] ?? null;
            if (($type === null) !== ($year === null) || ($type !== null && ($person === null || ! MembershipType::query()->whereKey($type)->exists()))
                || ($year !== null && ($year < 1900 || $year > LocalTime::today()->year + 1))) {
                throw ValidationException::withMessages(["lines.{$i}" => [(string) __('finance.opening.line_fee_invalid')]]);
            }
            $row = ['description' => $description, 'amount_cents' => $line['amount_cents'], 'person_id' => $person];
            if ($type !== null && $year !== null) {
                $period = FeePeriod::ofYear($year);
                $row += ['membership_type_id' => $type, 'period' => $year, 'period_starts_on' => $period->start->toDateString(), 'period_ends_on' => $period->end->toDateString(),
                    'revenue_account_id' => $line['revenue_account_id'] ?? null, 'cost_center_id' => $line['cost_center_id'] ?? null];
            } else {
                try {
                    $row = Invoices::accountsOf($row + ['revenue_account_id' => $line['revenue_account_id'] ?? null, 'cost_center_id' => $line['cost_center_id'] ?? null]);
                } catch (RuntimeException $e) {
                    throw ValidationException::withMessages(["lines.{$i}" => [$e->getMessage()]]);
                }
            }
            $result[] = $row;
        }

        return $result;
    }

    /** @throws ValidationException */
    private static function date(string $value, string $field): Carbon
    {
        try {
            return Carbon::parse($value)->startOfDay();
        } catch (Throwable) {
            throw ValidationException::withMessages([$field => [(string) __('finance.opening.not_a_date')]]);
        }
    }
}
