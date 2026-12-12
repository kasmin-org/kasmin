<?php

use App\Support\Input\EmailAddress;
use App\Support\System\NotificationTargets;
use App\Support\System\UpgradeReport;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * N6: e-mail addresses are stored in one spelling – trimmed, Unicode NFC, small letters (App\Support\Input\EmailAddress). Every
 * way in does so from now on; this migration does it once for the addresses stored before: the addresses of people
 * (contact_points), of organisations, of the sender and its reply-to address, of events and emergency contacts, and the
 * settings with an address.
 *
 * An address of a person that would become the address of another person in small letters ("Max@example.org" of one person,
 * "max@example.org" of another) is left as it is: nothing is merged and no person gets the spelling of another one. The
 * report of the update and a system notification (button to the duplicates) name these addresses and people; the
 * administration decides (merge the two, or give one of them another address).
 *
 * In PHP, not in SQL: MariaDB and MySQL compare "Max" and "max" as the same text, and LOWER() does not know NFC. Running it
 * again changes nothing (the addresses are in small letters then; the ones left as they were are named again).
 */
return new class extends Migration
{
    private const int CHUNK = 500;

    /** The other tables and columns with an address. */
    private const array COLUMNS = [
        'organisations' => ['email'],
        'sender_profiles' => ['from_address', 'reply_to'],
        'events' => ['contact_email'],
        'emergency_contacts' => ['email'],
    ];

    /** The settings with an address (Settings::EMAILS when this migration was written). */
    private const array SETTINGS = ['organisation_email', 'mail_test_address', 'mail_test_address_last', 'initial_admin_email'];

    /** How many addresses of the collisions the report and the notification name. */
    private const int SHOWN = 20;

    public function up(): void
    {
        [$changed, $collisions] = Schema::hasTable('contact_points') ? $this->people() : [0, []];
        foreach (self::COLUMNS as $table => $columns) {
            foreach ($columns as $column) {
                $changed += Schema::hasTable($table) && Schema::hasColumn($table, $column) ? $this->column($table, $column) : 0;
            }
        }
        $changed += Schema::hasTable('system_meta') ? $this->settings() : 0;

        if ($changed > 0) {
            UpgradeReport::add('emails_lowercased', ['count' => $changed]);
        }
        if ($collisions !== []) {
            UpgradeReport::add('emails_case_collisions', ['count' => count($collisions), 'addresses' => $this->list($collisions)]);
            $this->notify($collisions);
        }
    }

    /**
     * The addresses of people. An address that would become the address of another person stays as it is.
     *
     * @return array{0: int, 1: array<string, list<string>>} the number of changed addresses; the addresses left as they were,
     *                                                       each with the people that have it in some spelling
     */
    private function people(): array
    {
        /** @var array<string, list<array{id: int, person: int, value: string}>> $byAddress */
        $byAddress = [];
        DB::table('contact_points')->where('type', 'email')->select(['id', 'person_id', 'value'])->orderBy('id')
            ->chunkById(self::CHUNK, function ($rows) use (&$byAddress): void {
                foreach ($rows as $row) {
                    $value = is_string($row->value) ? $row->value : '';
                    $number = fn (mixed $id): int => is_numeric($id) ? (int) $id : 0;
                    $byAddress[EmailAddress::normalise($value)][] = ['id' => $number($row->id), 'person' => $number($row->person_id), 'value' => $value];
                }
            });

        $changed = 0;
        $collisions = [];
        foreach ($byAddress as $address => $rows) {
            $people = array_unique(array_column($rows, 'person'));
            foreach ($rows as $row) {
                if ($row['value'] === $address) {
                    continue;
                }
                if (count($people) > 1) {
                    $collisions[$address] = $people;

                    continue;
                }
                DB::table('contact_points')->where('id', $row['id'])->update(['value' => $address]);
                $changed++;
            }
        }

        return [$changed, array_map(fn (array $people) => $this->names(array_values($people)), $collisions)];
    }

    /**
     * @param  list<int>  $ids
     * @return list<string>
     */
    private function names(array $ids): array
    {
        sort($ids);

        return array_values(DB::table('people')->whereIn('id', $ids)->orderBy('id')->get(['id', 'first_name', 'last_name'])
            ->map(fn (object $row): string => trim(implode(' ', array_filter([$row->first_name ?? null, $row->last_name ?? null], is_string(...)))).' (#'.(is_numeric($row->id) ? (int) $row->id : 0).')')
            ->all());
    }

    private function column(string $table, string $column): int
    {
        $changed = 0;
        DB::table($table)->whereNotNull($column)->select(['id', $column])->orderBy('id')
            ->chunkById(self::CHUNK, function ($rows) use ($table, $column, &$changed): void {
                foreach ($rows as $row) {
                    $value = $row->{$column};
                    if (is_string($value) && ($address = EmailAddress::normalise($value)) !== $value) {
                        DB::table($table)->where('id', $row->id)->update([$column => $address]);
                        $changed++;
                    }
                }
            });

        return $changed;
    }

    private function settings(): int
    {
        $changed = 0;
        foreach (DB::table('system_meta')->whereIn('key', self::SETTINGS)->get(['key', 'value']) as $row) {
            if (is_string($row->value) && ($address = EmailAddress::normalise($row->value)) !== $row->value) {
                DB::table('system_meta')->where('key', $row->key)->update(['value' => $address, 'updated_at' => now()]);
                $changed++;
            }
        }

        return $changed;
    }

    /**
     * The first addresses with their people: "max@example.org: Max Muster (#4), Max Muster (#9); …".
     *
     * @param  array<string, list<string>>  $collisions
     */
    private function list(array $collisions): string
    {
        $lines = [];
        foreach (array_slice($collisions, 0, self::SHOWN, true) as $address => $people) {
            $lines[] = $address.': '.implode(', ', $people);
        }

        return implode('; ', $lines).(count($collisions) > self::SHOWN ? ' …' : '');
    }

    /**
     * A system notification for the administrators, with the button to the duplicates (NotificationTargets).
     *
     * @param  array<string, list<string>>  $collisions
     */
    private function notify(array $collisions): void
    {
        if (! Schema::hasTable('system_notifications')) {
            return;
        }
        $count = count($collisions);
        DB::table('system_notifications')->updateOrInsert(['key' => 'email_case_collisions'], [
            'level' => 'warning', 'resolved_at' => null, ...NotificationTargets::for('email_case_collisions'),
            'title' => json_encode([
                'de' => 'E-Mail-Adressen in Kleinbuchstaben: '.$count.($count === 1 ? ' Adresse' : ' Adressen').' unverändert gelassen',
                'en' => 'E-mail addresses in small letters: '.$count.($count === 1 ? ' address' : ' addresses').' left as they were',
            ], JSON_UNESCAPED_UNICODE),
            'message' => json_encode([
                'de' => 'Kasmin speichert E-Mail-Adressen seit diesem Update in Kleinbuchstaben. Diese Adressen hätten danach zwei Personen gehört, nur anders geschrieben; sie bleiben deshalb, wie sie sind, und nichts wurde zusammengelegt: '
                    .$this->list($collisions).'. Bitte prüfen: Sind es dieselben Personen, auf der Seite „Doppelte Einträge“ zusammenführen; sonst einer der beiden eine andere Adresse geben.',
                'en' => 'Since this update Kasmin stores e-mail addresses in small letters. These addresses would then have belonged to two people, only written differently; so they stay as they are, and nothing was merged: '
                    .$this->list($collisions).'. Please check: if they are the same people, merge them on the page "Duplicates"; otherwise give one of them another address.',
            ], JSON_UNESCAPED_UNICODE),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
};
