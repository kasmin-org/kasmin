<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * A notification can need a right of its own besides its topic (0.34): the reminder before a date of an own field of
 * people expires goes only to subscribers who may see that field.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('notification_events') && ! Schema::hasColumn('notification_events', 'area')) {
            Schema::table('notification_events', function (Blueprint $table) {
                $table->string('area', 32)->nullable();
            });
        }
    }
};
