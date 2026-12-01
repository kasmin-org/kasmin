<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * BREAKING (0.44, P38): exactly one legal guardian per child. Children with several running legal guardians keep the paying
 * one (people.payer_id while it is one of them, otherwise the one linked first); the others become emergency contacts of
 * the child (name, phone, e-mail address, relation "legal guardian"), their guardianship ends yesterday and their own
 * person – with its login – stays. The update lists the children it changed in a system notification.
 *
 * Gone with it: the paying legal guardian of a child (people.payer_id – it is always the legal guardian), the order of the
 * legal guardians as emergency contacts (guardianships.emergency_sort), invitations of further legal guardians and the
 * confirmations of legal guardians named by minors on public forms (table guardian_invitations), the setting max_guardians.
 * New: emergency_contacts.email; public_forms.min_age (B1), for existing forms the age at which guardianships end.
 *
 * Every step checks what is there: MariaDB/MySQL commit every change of the schema, so an update that was cut off goes on
 * here instead of failing. Upgrade-only.
 */
return new class extends Migration
{
    /**
     * Not in one transaction: SQLite rebuilds "people" to drop the foreign key of payer_id, and inside a transaction it
     * cannot switch off the checks of the foreign keys – the rebuild would delete the contact data, links, registrations …
     * of everybody (as in 2027_05_10_100000). Each child is converted in a transaction of its own.
     */
    public $withinTransaction = false;

    public function up(): void
    {
        if (Schema::hasTable('emergency_contacts') && ! Schema::hasColumn('emergency_contacts', 'email')) {
            Schema::table('emergency_contacts', fn (Blueprint $table) => $table->string('email', 254)->nullable());
        }
        if (Schema::hasTable('public_forms') && ! Schema::hasColumn('public_forms', 'min_age')) {
            Schema::table('public_forms', fn (Blueprint $table) => $table->unsignedTinyInteger('min_age')->default(18));
            $age = (int) (DB::table('system_meta')->where('key', 'guardian_until_age')->value('value') ?? 18);
            DB::table('public_forms')->update(['min_age' => max(0, min(99, $age > 0 ? $age : 18))]);
        }
        if (Schema::hasTable('guardianships') && Schema::hasTable('emergency_contacts')) {
            $this->oneGuardianPerChild();
        }
        if (Schema::hasColumn('people', 'payer_id')) {
            if (collect(Schema::getForeignKeys('people'))->contains(fn (array $key) => $key['columns'] === ['payer_id'])) {
                Schema::table('people', fn (Blueprint $table) => $table->dropForeign(['payer_id']));
            }
            Schema::table('people', fn (Blueprint $table) => $table->dropColumn('payer_id'));
        }
        if (Schema::hasColumn('guardianships', 'emergency_sort')) {
            Schema::table('guardianships', fn (Blueprint $table) => $table->dropColumn('emergency_sort'));
        }
        Schema::dropIfExists('guardian_invitations');
        DB::table('system_meta')->where('key', 'max_guardians')->delete();
    }

    private function oneGuardianPerChild(): void
    {
        $today = now()->toDateString();
        $running = fn () => DB::table('guardianships')->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', $today));
        $children = $running()->select('child_id')->groupBy('child_id')->havingRaw('count(*) > 1')->pluck('child_id')->map(fn ($id) => (int) $id)->all();
        if ($children === []) {
            return;
        }
        // The language of the installation: the stored setting, otherwise the configuration (APP_LOCALE), as Language::current().
        $german = str_starts_with((string) (DB::table('system_meta')->where('key', 'default_locale')->value('value') ?? config('app.locale', 'de')), 'de');
        $relation = $german ? 'erziehungsberechtigt' : 'legal guardian'; // as the legal guardian on the safety sheet (forms.legal_guardian)
        $payers = Schema::hasColumn('people', 'payer_id');
        $report = [];
        foreach ($children as $child) {
            try {
                DB::transaction(function () use ($child, $running, $payers, $relation, &$report) {
                    $ids = $running()->where('child_id', $child)->orderBy('id')->pluck('guardian_id')->map(fn ($id) => (int) $id)->all();
                    $payer = $payers ? DB::table('people')->where('id', $child)->value('payer_id') : null;
                    $keep = in_array((int) $payer, $ids, true) ? (int) $payer : $ids[0];
                    $others = array_values(array_diff($ids, [$keep]));
                    $names = [];
                    $sort = (int) DB::table('emergency_contacts')->where('person_id', $child)->max('sort');
                    foreach (DB::table('people')->whereIn('id', $others)->orderBy('id')->get() as $other) {
                        if ($other->anonymised_at !== null) {
                            continue; // nothing left to call: no contact, and the report does not call it one
                        }
                        $name = mb_substr(trim($other->first_name.' '.$other->last_name), 0, 120);
                        $names[] = $name;
                        $value = fn (string $type) => DB::table('contact_points')->where('person_id', $other->id)->where('type', $type)
                            ->orderByDesc('is_primary')->orderBy('id')->value('value');
                        $phone = mb_substr(trim((string) $value('phone')), 0, 40);
                        $email = $value('email');
                        $email = is_string($email) && $email !== '' ? mb_substr($email, 0, 254) : null;
                        $same = DB::table('emergency_contacts')->where('person_id', $child)->where('name', $name)->where('phone', $phone)->first();
                        if ($same !== null) {
                            if ($same->email === null && $email !== null) {
                                DB::table('emergency_contacts')->where('id', $same->id)->update(['email' => $email, 'updated_at' => now()]);
                            }

                            continue;
                        }
                        DB::table('emergency_contacts')->insert([
                            'person_id' => $child, 'name' => $name, 'relation' => $relation, 'phone' => $phone, 'email' => $email, 'note' => null,
                            'sort' => ++$sort, 'created_at' => now(), 'updated_at' => now(),
                        ]);
                    }
                    $running()->where('child_id', $child)->whereIn('guardian_id', $others)->update(['ends_on' => now()->subDay()->toDateString(), 'updated_at' => now()]);
                    if ($payers) {
                        DB::table('people')->where('id', $child)->update(['payer_id' => $keep]);
                    }
                    $person = DB::table('people')->where('id', $child)->first(['first_name', 'last_name']);
                    $kept = DB::table('people')->where('id', $keep)->first(['first_name', 'last_name']);
                    $report[] = ['child' => trim(($person->first_name ?? '').' '.($person->last_name ?? '')), 'kept' => trim(($kept->first_name ?? '').' '.($kept->last_name ?? '')), 'others' => $names];
                });
            } catch (Throwable $e) {
                report($e); // best effort (N1): the upgrade goes on; the child keeps its links and the notification says so
                $report[] = ['child' => '#'.$child, 'kept' => '?', 'others' => [], 'failed' => true];
            }
        }
        $this->notify($report);
    }

    /** @param  list<array{child: string, kept: string, others: list<string>, failed?: bool}>  $report */
    private function notify(array $report): void
    {
        if (! Schema::hasTable('system_notifications') || $report === []) {
            return;
        }
        $shown = array_slice($report, 0, 100);
        $lines = fn (string $locale) => implode('; ', array_map(fn (array $row) => ($row['failed'] ?? false)
            ? $row['child'].($locale === 'de' ? ': nicht umgestellt' : ': not changed')
            : $row['child'].' → '.$row['kept'].($row['others'] === [] ? '' : ' ('.($locale === 'de' ? 'Notfallkontakt: ' : 'emergency contact: ').implode(', ', $row['others']).')'), $shown));
        $more = count($report) - count($shown);
        DB::table('system_notifications')->updateOrInsert(['key' => 'one_legal_guardian_per_child'], [
            'level' => 'info', 'url' => '/admin/people', 'resolved_at' => null,
            'title' => json_encode(['de' => 'Eine erziehungsberechtigte Person je Kind: '.count($report).(count($report) === 1 ? ' Kind' : ' Kinder').' umgestellt',
                'en' => 'One legal guardian per child: '.count($report).(count($report) === 1 ? ' child' : ' children').' changed'], JSON_UNESCAPED_UNICODE),
            'message' => json_encode([
                'de' => 'Seit 0.44 hat jedes Kind genau eine erziehungsberechtigte Person. Bei diesen Kindern bleibt die zahlende Person; die anderen Erziehungsberechtigten sind jetzt Notfallkontakte des Kindes (Name, Telefon, E-Mail), ihre Verbindung zum Kind endete gestern, ihr eigenes Konto bleibt: '
                    .$lines('de').($more > 0 ? ' … und '.$more.' weitere.' : '.').' Einen Wechsel macht die Verwaltung auf der Personenseite des Kindes.',
                'en' => 'Since 0.44 every child has exactly one legal guardian. These children keep their paying legal guardian; the other legal guardians are now emergency contacts of the child (name, phone, e-mail address), their link to the child ended yesterday, their own account stays: '
                    .$lines('en').($more > 0 ? ' … and '.$more.' more.' : '.').' The administration changes the legal guardian on the person page of the child.',
            ], JSON_UNESCAPED_UNICODE),
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }
};
