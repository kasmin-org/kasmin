<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Flat rates belong to the event (R39): each event has its own list (name, amount per unit, unit, expense account and
 * cost centre), and the administration assigns a rate to a person with a quantity, which makes an expense claim. The
 * global list of the invoice settings ("expense_flat_rates") is no longer used; administrators of an installation that
 * had one get a system notification with its lines, so that they can enter them at the events.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('event_flat_rates')) {
            Schema::create('event_flat_rates', function (Blueprint $table) {
                $table->id();
                $table->foreignId('event_id')->constrained()->cascadeOnDelete();
                $table->string('name', 80);
                $table->bigInteger('amount_cents'); // per unit
                $table->string('unit', 12)->default('once'); // km, day, night, hour, piece, once
                $table->foreignId('account_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('cost_center_id')->nullable()->constrained()->nullOnDelete();
                $table->unsignedInteger('sort')->default(0);
                $table->timestamps();
                $table->index(['event_id', 'sort']);
            });
        }
        if (! Schema::hasColumn('expense_claims', 'event_flat_rate_id')) {
            Schema::table('expense_claims', function (Blueprint $table) {
                $table->foreignId('event_flat_rate_id')->nullable()->constrained('event_flat_rates')->nullOnDelete();
            });
        }
        if (! Schema::hasColumn('expense_claims', 'quantity')) {
            Schema::table('expense_claims', function (Blueprint $table) {
                $table->decimal('quantity', 10, 2)->nullable();
            });
        }

        $old = trim((string) DB::table('system_meta')->where('key', 'expense_flat_rates')->value('value'));
        if ($old !== '' && DB::table('users')->exists() && Schema::hasTable('system_notifications')) {
            $lines = mb_substr(implode('; ', array_filter(array_map(trim(...), preg_split('/\R/', $old) ?: []))), 0, 1000);
            DB::table('system_notifications')->insertOrIgnore([
                'key' => 'expense_flat_rates_moved', 'level' => 'warning', 'url' => '/admin/events',
                'title' => json_encode(['de' => 'Pauschalen gehören jetzt zur Veranstaltung', 'en' => 'Flat rates now belong to the event'], JSON_UNESCAPED_UNICODE),
                'message' => json_encode([
                    'de' => 'Pauschalen (z. B. Kilometergeld) legen Sie jetzt je Veranstaltung an (Veranstaltung öffnen → Pauschalen) und weisen sie dort Personen mit einer Menge zu; im Portal wählt sie niemand mehr selbst. Die bisherige Liste der Rechnungseinstellungen wird nicht mehr verwendet. Sie enthielt: '.$lines,
                    'en' => 'Flat rates (e.g. mileage) are now set up per event (open the event → Flat rates) and assigned there to people with a quantity; nobody chooses them in the portal any more. The previous list of the invoice settings is no longer used. It held: '.$lines,
                ], JSON_UNESCAPED_UNICODE),
                'created_at' => now(), 'updated_at' => now(),
            ]);
        }
    }
};
