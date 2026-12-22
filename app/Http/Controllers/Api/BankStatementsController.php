<?php

namespace App\Http\Controllers\Api;

use App\Models\Account;
use App\Support\Accounting\Accounting;
use App\Support\Files\StoredFiles;
use App\Support\Finance\BankStatement;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/**
 * The export of a bank account, taken in as by "Import bank statement" in the admin interface. Scope: finance:write.
 */
class BankStatementsController extends ApiController
{
    /**
     * Takes in a bank statement: every incoming line becomes a payment and is matched with the open invoices (a fully paid invoice
     * sends its confirmation, as in the interface; with quiet true it does not – for a statement of the past, e.g. when taking
     * over from another system); outgoing lines go to the bank reconciliation, only while the accounting is
     * used. Lines taken in before are skipped, so the same file can be sent again.
     *
     * Send it as multipart/form-data (file: CSV or XLSX, at most 10 MB), or the text of a CSV file in content. columns says in which
     * column, counted from 1, date, amount, reference, name and iban are; date_format is d.m.Y, Y-m-d, d/m/Y or m/d/Y, delimiter ; , or
     * tab, skip_rows the number of heading lines. What is left out is as in the last file of the interface. With several
     * bank accounts, account (id, name or IBAN) says to which one the file belongs.
     *
     * The answer counts the lines: imported, matched and suggested among them, duplicates (known already), outgoing and
     * outgoing_matched, ambiguous (an amount like 0.125, not taken in), remaining (not reached in time: send the same file again).
     */
    public function store(Request $request): JsonResponse
    {
        $this->scope('finance:write');
        $request->validate([
            'file' => ['required_without:content', 'file', 'max:'.BankStatement::MAX_KB, 'mimetypes:text/csv,text/plain,application/csv,application/vnd.ms-excel,application/vnd.openxmlformats-officedocument.spreadsheetml.sheet', 'extensions:csv,txt,xlsx'],
            'content' => ['required_without:file', 'prohibits:file', 'string', 'max:'.(BankStatement::MAX_KB * 1024)],
            'account' => ['sometimes', 'nullable'],
            'columns' => ['sometimes', 'array:'.implode(',', BankStatement::COLUMNS)], 'columns.*' => ['nullable', 'integer', 'min:1', 'max:200'],
            'skip_rows' => ['sometimes', 'integer', 'min:0', 'max:100'], 'delimiter' => ['sometimes', Rule::in([...BankStatement::DELIMITERS, 'tab'])],
            'date_format' => ['sometimes', Rule::in(array_keys(BankStatement::DATE_FORMATS))], 'quiet' => ['sometimes', 'boolean'],
        ]);
        $quiet = $request->boolean('quiet');
        $given = $request->only(['skip_rows', 'delimiter', 'date_format']) + (array) $request->input('columns', []);
        $layout = BankStatement::with(BankStatement::layout(), ['delimiter' => $request->input('delimiter') === 'tab' ? "\t" : $request->input('delimiter', BankStatement::layout()['delimiter'])] + $given);
        if (! isset($layout['date'], $layout['amount'], $layout['reference'])) {
            throw ValidationException::withMessages(['columns' => ['Say in which columns date, amount and reference are.']]);
        }
        $bank = $this->bank($request->input('account'));
        $upload = $request->file('file');
        if ($upload instanceof UploadedFile) {
            return response()->json(['data' => BankStatement::import($upload->getPathname(), Str::limit(basename($upload->getClientOriginalName()), 150, ''), $layout, $bank, $quiet)]);
        }
        $path = BankStatement::UPLOADS.'/'.Str::uuid().'.csv';
        try {
            Storage::disk('local')->put($path, $request->string('content')->toString());

            return response()->json(['data' => BankStatement::import(Storage::disk('local')->path($path), 'statement.csv', $layout, $bank, $quiet)]);
        } finally {
            StoredFiles::delete($path, BankStatement::UPLOADS); // bank data is not kept as a file
        }
    }

    /** The bank account of the statement; with several of them it has to be named. */
    private function bank(mixed $ref): ?Account
    {
        if (! Accounting::used()) {
            return null;
        }
        $banks = BankStatement::banks();
        if ($ref === null || $ref === '') {
            if ($banks->count() > 1) {
                throw ValidationException::withMessages(['account' => ['There are several bank accounts. Say which one the statement belongs to: '.$banks->map(fn (Account $a): string => $a->id.' '.$a->label())->implode(', ').'.']]);
            }

            return null;
        }
        $wanted = is_scalar($ref) ? Str::upper(str_replace(' ', '', (string) $ref)) : '';
        $fits = fn (Account $a): bool => in_array($wanted, array_map(fn (mixed $text): string => is_scalar($text) ? Str::upper(str_replace(' ', '', (string) $text)) : '', [$a->id, $a->name, $a->iban]), true);

        return Arr::first($banks->all(), $fits) ?? throw ValidationException::withMessages(['account' => ['There is no bank account with this id, name or IBAN.']]);
    }
}
