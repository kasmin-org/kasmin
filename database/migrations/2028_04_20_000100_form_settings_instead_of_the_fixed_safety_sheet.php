<?php

use App\Support\Install\AfterMigrations;
use App\Support\Install\MailTemplateDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Query\Builder;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * N4: what only the form with the key "safety_sheet" (and partly every form with emergency contacts) did becomes settings
 * of every person form:
 *
 *   health_data      "Contains health data": lists of the safety role, notification "safety data changed", a child sees
 *                    its own form only once it is filled in
 *   send_reminders   "Send reminders": the automation and the button "Remind" of the list "Still missing"
 *   track_missing    "Ask for it for events": list "Still missing", dashboard, tasks in the portal, confirmation period of
 *                    an event
 *   *_template_id    the mail templates of the form: request, yearly confirmation, reminder, thank-you mail
 *   min_age/max_age  from/up to which age the form applies; "applies until age 16" becomes "up to age 15"
 *
 * The safety sheet and every form with emergency contacts (e.g. "Emergency contact and health") get all three settings
 * and the templates they used so far – they work as before. The category "Safety sheet" of the mail templates becomes
 * "Forms"; the texts of the templates stay as they are. Counters of the reminder automation get the form in their key.
 * Upgrade-only.
 */
return new class extends Migration
{
    private const array TEMPLATES = ['request' => 'safety_sheet_request', 'confirm' => 'safety_sheet_confirm', 'reminder' => 'safety_sheet_reminder', 'thanks' => 'safety_sheet_thanks'];

    public function up(): void
    {
        if (! Schema::hasTable('forms')) {
            return;
        }
        Schema::table('forms', function (Blueprint $table) {
            if (! Schema::hasColumn('forms', 'health_data')) {
                $table->boolean('health_data')->default(false);
                $table->boolean('send_reminders')->default(false);
                $table->boolean('track_missing')->default(false);
                $table->unsignedTinyInteger('min_age')->nullable();
            }
            foreach (array_keys(self::TEMPLATES) as $kind) {
                if (! Schema::hasColumn('forms', $kind.'_template_id')) {
                    $table->foreignId($kind.'_template_id')->nullable()->constrained('mail_templates')->nullOnDelete();
                }
            }
        });
        if (Schema::hasColumn('forms', 'applies_until_age') && ! Schema::hasColumn('forms', 'max_age')) {
            Schema::table('forms', fn (Blueprint $table) => $table->renameColumn('applies_until_age', 'max_age'));
            // "Up to and including": a form that applied until the 16th birthday applies up to age 15.
            DB::table('forms')->whereNotNull('max_age')->where('max_age', '>', 0)->update(['max_age' => DB::raw('max_age - 1')]);
        }

        $templates = Schema::hasTable('mail_templates') ? DB::table('mail_templates')->whereIn('key', self::TEMPLATES)->pluck('id', 'key')->all() : [];
        $flagged = array_map(fn ($id): int => is_numeric($id) ? (int) $id : 0, DB::table('forms')->where('kind', 'person')->where(fn (Builder $q) => $q->where('key', 'safety_sheet')->orWhere('family_emergency_contacts', true))->pluck('id')->all());
        foreach ($flagged as $id) {
            $values = ['health_data' => true, 'send_reminders' => true, 'track_missing' => true];
            foreach (self::TEMPLATES as $kind => $key) {
                $values[$kind.'_template_id'] = $templates[$key] ?? null;
            }
            DB::table('forms')->where('id', $id)->update($values);
        }
        // A reminder automation that names another form keeps reminding of it, with the mails it sent so far (review N4).
        foreach ($this->remindedForms() as $id) {
            if (! in_array($id, $flagged, true)) {
                $values = ['send_reminders' => true];
                foreach (self::TEMPLATES as $kind => $key) {
                    $values[$kind.'_template_id'] = $kind === 'thanks' ? null : ($templates[$key] ?? null);
                }
                DB::table('forms')->where('id', $id)->update($values);
            }
        }

        if (Schema::hasTable('mail_templates')) {
            DB::table('mail_templates')->where('category', 'safety_sheet')->update(['category' => 'forms']);
            if (Schema::hasColumn('mail_templates', 'group')) {
                DB::table('mail_templates')->where('is_standard', true)->whereIn('key', self::TEMPLATES)->update(['group' => 'form']);
            }
            // The general templates "Fill in a form", "Confirm a form", "Form reminder" and "Thank you for a form".
            AfterMigrations::request(MailTemplateDefaults::class);
        }

        $this->counters();
    }

    /** @return list<int> the forms the reminder automations name (before N4: "safety_sheet" when they name none) */
    private function remindedForms(): array
    {
        if (! Schema::hasTable('automations')) {
            return [];
        }
        $ids = [];
        foreach (DB::table('automations')->where('action', 'safety_sheet_reminder')->get(['config']) as $automation) {
            $config = is_string($automation->config) ? json_decode($automation->config, true) : null;
            $key = is_array($config) && is_string($config['form'] ?? null) && $config['form'] !== '' ? $config['form'] : 'safety_sheet';
            $id = DB::table('forms')->where('key', $key)->where('kind', 'person')->value('id');
            if (is_numeric($id)) {
                $ids[] = (int) $id;
            }
        }

        return array_values(array_unique($ids));
    }

    /** "event:3:household:5" of the reminder automation becomes "form:<id>:event:3:household:5" (one counter per form). */
    private function counters(): void
    {
        if (! Schema::hasTable('automations') || ! Schema::hasTable('automation_subjects')) {
            return;
        }
        foreach (DB::table('automations')->where('action', 'safety_sheet_reminder')->get(['id', 'config']) as $automation) {
            $config = is_string($automation->config) ? json_decode($automation->config, true) : null;
            $key = is_array($config) && is_string($config['form'] ?? null) && $config['form'] !== '' ? $config['form'] : 'safety_sheet';
            $form = DB::table('forms')->where('key', $key)->value('id');
            if (! is_numeric($form)) {
                continue;
            }
            foreach (DB::table('automation_subjects')->where('automation_id', $automation->id)->where('subject', 'like', 'event:%')->get(['id', 'subject']) as $row) {
                $subject = is_string($row->subject) ? $row->subject : '';
                DB::table('automation_subjects')->where('id', $row->id)->update(['subject' => mb_substr('form:'.(int) $form.':'.$subject, 0, 120)]);
            }
        }
    }
};
