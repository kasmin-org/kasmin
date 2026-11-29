<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * BREAKING (0.34, R2 new): the family is no longer a structure of its own. Who is linked through child ↔ legal guardian
 * is one family automatically; every person has an address and emergency contacts of its own, and every child one paying
 * legal guardian. Existing families are converted once (best effort: links stay, the invoice recipient becomes the paying
 * person, the address goes to every member without one, the further emergency contacts to the invoice recipient or the
 * first legal guardian); then families, their members and their emergency contacts are dropped, and so are the links of
 * invoices, payments, refunds, mails, answers and invitations to a family. Credits belong to the paying person (R22).
 * Upgrade-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('people', function (Blueprint $table) {
            if (! Schema::hasColumn('people', 'street')) {
                $table->string('street', 200)->nullable();
                $table->string('postal_code', 16)->nullable();
                $table->string('city', 120)->nullable();
                $table->string('country', 2)->nullable();
            }
            if (! Schema::hasColumn('people', 'payer_id')) {
                $table->foreignId('payer_id')->nullable()->constrained('people')->nullOnDelete(); // the paying legal guardian of a child
            }
        });
        if (! Schema::hasTable('emergency_contacts')) {
            Schema::create('emergency_contacts', function (Blueprint $table) {
                $table->id();
                $table->foreignId('person_id')->constrained('people')->cascadeOnDelete(); // who entered them; they apply to the person and its children
                $table->string('name', 120);
                $table->string('relation', 60)->nullable();
                $table->string('phone', 40);
                $table->string('note', 250)->nullable();
                $table->unsignedInteger('sort')->default(0);
                $table->timestamps();
            });
        }
        if (! Schema::hasColumn('payments', 'payer_id')) {
            Schema::table('payments', function (Blueprint $table) {
                $table->foreignId('payer_id')->nullable()->constrained('people')->nullOnDelete(); // whose credit it is (R22)
            });
        }
        if (! Schema::hasColumn('registration_answers', 'person_id')) {
            Schema::table('registration_answers', function (Blueprint $table) {
                // Answers given once per family: kept at the first child they were given for; found again through the family.
                $table->foreignId('person_id')->nullable()->constrained('people')->cascadeOnDelete();
                $table->index(['event_id', 'form_id', 'person_id']);
            });
        }

        if (Schema::hasTable('households')) {
            foreach (DB::table('households')->orderBy('id')->get() as $household) {
                try {
                    /** @var object{id: int, invoice_recipient_id: int|null, street: string|null, postal_code: string|null, city: string|null, country: string|null} $household */
                    $this->convert($household);
                } catch (Throwable $e) {
                    report($e); // best effort (N1): a family that cannot be converted is lost, the upgrade goes on
                }
            }
            $this->payments();
            $this->answers();
        }

        // Up to 0.33 at most five legal guardians per family; from now on per child, three by default.
        if (DB::table('system_meta')->where('key', 'max_guardians')->value('value') === '5') {
            DB::table('system_meta')->where('key', 'max_guardians')->update(['value' => '3', 'updated_at' => now()]);
        }
        // The placeholder of the family name is gone; the last name of the recipient comes closest.
        foreach (DB::table('mail_template_contents')->get() as $content) {
            $changes = [];
            foreach (['subject', 'html', 'text'] as $column) {
                $value = $content->{$column};
                if (is_string($value) && str_contains($value, 'family.name')) {
                    $changes[$column] = str_replace('family.name', 'recipient.last_name', $value);
                }
            }
            if ($changes !== []) {
                DB::table('mail_template_contents')->where('id', $content->id)->update($changes + ['updated_at' => now()]);
            }
        }
        // Old import batches cannot bring back a family any more.
        DB::table('import_records')->where('model_type', 'App\\Models\\Household')->delete();

        $this->expireFamilyPlans();
        $this->dropFamilies();
    }

    /** @param  object{id: int, invoice_recipient_id: int|null, street: string|null, postal_code: string|null, city: string|null, country: string|null}  $household */
    private function convert(object $household): void
    {
        $members = DB::table('household_members')->where('household_id', $household->id)->orderBy('id')->get();
        $guardians = $members->where('role', 'guardian')->pluck('person_id')->map(fn ($id) => (int) $id)->values()->all();
        $children = $members->where('role', 'child')->pluck('person_id')->map(fn ($id) => (int) $id)->values()->all();
        $recipient = $household->invoice_recipient_id !== null ? (int) $household->invoice_recipient_id : null;

        foreach ($children as $child) {
            foreach ($guardians as $guardian) {
                if ($guardian !== $child) {
                    DB::table('guardianships')->insertOrIgnore(['guardian_id' => $guardian, 'child_id' => $child, 'created_at' => now(), 'updated_at' => now()]);
                }
            }
            if (DB::table('people')->where('id', $child)->value('payer_id') !== null) {
                continue;
            }
            $active = $this->activeGuardians($child);
            $payer = in_array($recipient, $active, true) ? $recipient : (array_values(array_intersect($guardians, $active))[0] ?? $active[0] ?? null);
            if ($payer !== null) {
                DB::table('people')->where('id', $child)->update(['payer_id' => $payer]);
            }
        }

        // Cut to the columns of the person (MariaDB/MySQL refuse longer values; the family columns were longer).
        $cut = fn (mixed $value, int $length) => $value !== null && trim((string) $value) !== '' ? mb_substr(trim((string) $value), 0, $length) : null;
        $address = ['street' => $cut($household->street, 200), 'postal_code' => $cut($household->postal_code, 16), 'city' => $cut($household->city, 120)];
        if (array_filter($address, fn ($v) => $v !== null) !== []) {
            $country = $cut($household->country ?? null, 2);
            DB::table('people')->whereIn('id', $members->pluck('person_id')->all())->whereNull('street')->whereNull('postal_code')->whereNull('city')
                ->update($address + ['country' => $country !== null ? mb_strtoupper($country) : null]);
        }

        if (Schema::hasTable('household_emergency_contacts')) {
            $owner = in_array($recipient, $guardians, true) ? $recipient : ($guardians[0] ?? null);
            $owners = $owner !== null ? [$owner] : $children;
            foreach (DB::table('household_emergency_contacts')->where('household_id', $household->id)->orderBy('sort')->orderBy('id')->get() as $contact) {
                foreach ($owners as $person) {
                    $known = DB::table('emergency_contacts')->where('person_id', $person)->where('name', mb_substr((string) $contact->name, 0, 120))->where('phone', mb_substr((string) $contact->phone, 0, 40))->exists();
                    if (! $known) {
                        DB::table('emergency_contacts')->insert([
                            'person_id' => $person, 'name' => mb_substr((string) $contact->name, 0, 120), 'relation' => $contact->relation !== null ? mb_substr((string) $contact->relation, 0, 60) : null,
                            'phone' => mb_substr((string) $contact->phone, 0, 40), 'note' => $contact->note !== null ? mb_substr((string) $contact->note, 0, 250) : null,
                            'sort' => (int) $contact->sort, 'created_at' => now(), 'updated_at' => now(),
                        ]);
                    }
                }
            }
        }
    }

    /** @return list<int> */
    private function activeGuardians(int $child): array
    {
        return array_values(DB::table('guardianships')->where('child_id', $child)
            ->where(fn ($q) => $q->whereNull('ends_on')->orWhereDate('ends_on', '>=', now()->toDateString()))
            ->orderBy('id')->pluck('guardian_id')->map(fn ($id) => (int) $id)->all());
    }

    /** Payments: whose credit or invoice it is – the payer of the invoice, the refund, or the family's invoice recipient. */
    private function payments(): void
    {
        if (! Schema::hasColumn('payments', 'household_id')) {
            return;
        }
        DB::table('payments')->whereNull('payer_id')->orderBy('id')->chunkById(500, function (Collection $payments) {
            foreach ($payments as $payment) {
                $payer = $payment->invoice_id !== null ? DB::table('invoices')->where('id', $payment->invoice_id)->value('payer_id') : null;
                $payer ??= DB::table('refunds')->where('payment_id', $payment->id)->whereNotNull('payer_id')->orderByDesc('id')->value('payer_id');
                if ($payer === null && $payment->household_id !== null) {
                    $payer = DB::table('invoices')->where('household_id', $payment->household_id)->whereNotNull('payer_id')->orderByDesc('id')->value('payer_id')
                        ?? DB::table('households')->where('id', $payment->household_id)->value('invoice_recipient_id')
                        ?? DB::table('household_members')->where('household_id', $payment->household_id)->where('role', 'guardian')->orderBy('id')->value('person_id');
                }
                if ($payer !== null && DB::table('people')->where('id', $payer)->exists()) {
                    DB::table('payments')->where('id', $payment->id)->update(['payer_id' => (int) $payer]);
                }
            }
        });
        // Refunds of a family's credit (0.33 stored only the family) and invoices to a family without a payer: the payer of
        // the payment, otherwise the invoice recipient or the first legal guardian of the family – so that no credit and no
        // invoice is left without a person once the families are gone.
        $ofFamily = fn (int $household) => DB::table('households')->where('id', $household)->value('invoice_recipient_id')
            ?? DB::table('household_members')->where('household_id', $household)->where('role', 'guardian')->orderBy('id')->value('person_id');
        foreach (['refunds', 'invoices'] as $table) {
            if (! Schema::hasColumn($table, 'household_id') || ! Schema::hasColumn($table, 'payer_id')) {
                continue;
            }
            DB::table($table)->whereNull('payer_id')->whereNotNull('household_id')->orderBy('id')->chunkById(500, function (Collection $rows) use ($table, $ofFamily) {
                foreach ($rows as $row) {
                    $payer = $table === 'refunds' && ($row->payment_id ?? null) !== null ? DB::table('payments')->where('id', $row->payment_id)->value('payer_id') : null;
                    $payer ??= $ofFamily((int) $row->household_id);
                    if ($payer !== null && DB::table('people')->where('id', $payer)->exists()) {
                        DB::table($table)->where('id', $row->id)->update(['payer_id' => (int) $payer]);
                    }
                }
            });
        }
    }

    /** Answers of a family: kept at the first child of the family that takes part in the event. */
    private function answers(): void
    {
        if (! Schema::hasColumn('registration_answers', 'household_id')) {
            return;
        }
        foreach (DB::table('registration_answers')->whereNotNull('household_id')->get() as $answer) {
            $children = DB::table('household_members')->where('household_id', $answer->household_id)->where('role', 'child')->orderBy('id')->pluck('person_id');
            $person = DB::table('participations')->where('event_id', $answer->event_id)->whereIn('person_id', $children)->orderBy('id')->value('person_id') ?? $children->first();
            $person !== null
                ? DB::table('registration_answers')->where('id', $answer->id)->update(['person_id' => (int) $person])
                : DB::table('registration_answers')->where('id', $answer->id)->delete();
        }
    }

    /**
     * Requests for approval made before the update name families in their plan ("group:12"): such a run would report
     * "already invoiced" and invoice nobody. They end as out of date; the next run plans by paying person.
     */
    private function expireFamilyPlans(): void
    {
        if (! Schema::hasTable('automation_runs')) {
            return;
        }
        DB::table('automation_runs')->where('status', 'pending_approval')->orderBy('id')->chunkById(200, function (Collection $runs) {
            foreach ($runs as $run) {
                $plan = json_decode((string) $run->plan, true);
                $old = is_array($plan) && collect($plan)->contains(fn ($item) => is_array($item) && preg_match('/^group:p?\d+$/', (string) ($item['key'] ?? '')) === 1);
                if ($old) {
                    DB::table('automation_runs')->where('id', $run->id)->update(['status' => 'expired', 'comment' => 'plan out of date: families were replaced by paying people (0.34)', 'updated_at' => now()]);
                }
            }
        });
    }

    private function dropFamilies(): void
    {
        // Each step checks what is left: MariaDB/MySQL commit every change of the schema, so an update that was cut off
        // between them continues here instead of failing on an index or key that is already gone.
        foreach (['registration_answers', 'invoices', 'payments', 'refunds', 'outgoing_mails', 'incoming_mails', 'guardian_invitations'] as $name) {
            if (! Schema::hasColumn($name, 'household_id')) {
                continue;
            }
            if ($name === 'registration_answers' && Schema::hasIndex($name, ['event_id', 'household_id', 'form_id'], 'unique')) {
                Schema::table($name, fn (Blueprint $table) => $table->dropUnique(['event_id', 'household_id', 'form_id']));
            }
            if (collect(Schema::getForeignKeys($name))->contains(fn (array $key) => $key['columns'] === ['household_id'])) {
                Schema::table($name, fn (Blueprint $table) => $table->dropForeign(['household_id']));
            }
            Schema::table($name, fn (Blueprint $table) => $table->dropColumn('household_id'));
        }
        Schema::dropIfExists('household_emergency_contacts');
        Schema::dropIfExists('household_members');
        Schema::dropIfExists('households');
    }
};
