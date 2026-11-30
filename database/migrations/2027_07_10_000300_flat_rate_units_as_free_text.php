<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * 0.39 (Q18): the unit of a flat rate is free text with suggestions – the standard units (km, day, night, hour, piece) stay
 * keys and are shown translated, any other unit is stored as typed (up to 30 characters). No unit is a fixed amount without
 * a quantity: the unit "once" of the fixed list before becomes empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('event_flat_rates') || ! Schema::hasColumn('event_flat_rates', 'unit')) {
            return;
        }
        Schema::table('event_flat_rates', fn (Blueprint $table) => $table->string('unit', 30)->nullable()->default(null)->change());
        DB::table('event_flat_rates')->where('unit', 'once')->update(['unit' => null]);
    }
};
