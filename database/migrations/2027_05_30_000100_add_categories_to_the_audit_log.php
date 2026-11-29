<?php

use App\Support\Audit\Audit;
use App\Support\Audit\AuditCategories;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Every entry of the audit log has exactly one category (Q6, App\Support\Audit\AuditCategories). New entries get it when
 * they are written; this gives it to the entries that are there: by their action (prefixes first, then the models of the
 * automatic entries, then exact actions), and safety data for the entries of forms with confidential fields and of lists
 * with health data. Unknown actions stay "system". The log is append-only for the application; only this upgrade writes
 * the new column of old entries. Upgrade-only; running it again changes nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('audit_events')) {
            return;
        }
        if (! Schema::hasColumn('audit_events', 'category')) {
            Schema::table('audit_events', function (Blueprint $table) {
                $table->string('category', 20)->default(AuditCategories::FALLBACK)->after('action');
                $table->index(['category', 'id']);
            });
            Audit::forgetSchema(); // entries written later in this run get their category
        }
        $patterns = AuditCategories::patterns();
        // Prefixes, then exact actions, so that the exact ones win (e.g. person.emergency_contacts_viewed is safety data).
        foreach ([true, false] as $prefixes) {
            foreach ($patterns as $category => $list) {
                $chosen = array_values(array_filter($list, fn (string $p) => str_ends_with($p, '.') === $prefixes));
                foreach (array_chunk($chosen, 50) as $chunk) {
                    $query = DB::table('audit_events')->where('category', '!=', $category);
                    if ($prefixes) {
                        $query->where(function ($any) use ($chunk) {
                            foreach ($chunk as $prefix) {
                                $any->orWhere('action', 'like', $prefix.'%');
                            }
                        });
                    } else {
                        $query->whereIn('action', $chunk);
                    }
                    $query->update(['category' => $category]);
                }
            }
        }
        $this->confidential();
    }

    /** Saved forms with confidential fields (the safety sheet) and exported lists with health data are safety data. */
    private function confidential(): void
    {
        $forms = Schema::hasTable('form_fields') && Schema::hasTable('forms')
            ? DB::table('form_fields')->join('forms', 'forms.id', '=', 'form_fields.form_id')->whereIn('form_fields.sensitivity', ['health', 'identity'])->distinct()->pluck('forms.key')->map(fn ($k) => (string) $k)->all()
            : [];
        DB::table('audit_events')->whereIn('action', AuditCategories::CONFIDENTIAL)->where('category', '!=', 'safety')->whereNotNull('meta')
            ->orderBy('id')->select(['id', 'action', 'meta'])->chunkById(1000, function ($rows) use ($forms) {
                $ids = [];
                foreach ($rows as $row) {
                    // JSON is read in PHP: MariaDB and MySQL store and compare it differently.
                    $meta = json_decode((string) $row->meta, true);
                    if (is_array($meta) && (($meta['confidential'] ?? false) === true || (str_starts_with((string) $row->action, 'form.') && in_array($meta['form'] ?? null, $forms, true)))) {
                        $ids[] = $row->id;
                    }
                }
                if ($ids !== []) {
                    DB::table('audit_events')->whereIn('id', $ids)->update(['category' => 'safety']);
                }
            });
    }
};
