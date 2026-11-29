<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Recurring dates (V14, 0.35): an event repeated by a rule (every week on chosen days, every month on a day or on the first
 * … last weekday, every n days; until a date or a number of dates). Every date is an event of its own – with its own
 * registrations, status and changes – copied from the event the recurrence was made from.
 * - event_recurrences: the rule; source_event_id is the event the dates are copied from (the first date).
 * - events.recurrence_id / recurrence_date: the recurrence of a date and its day by the rule (it stays when the date is
 *   moved, so Kasmin knows which day of the rule the event stands for).
 * Column names avoid words that MySQL reserves (interval, until, count); the API calls them interval, until and count.
 * Upgrade-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('event_recurrences')) {
            Schema::create('event_recurrences', function (Blueprint $table) {
                $table->id();
                $table->string('frequency', 8); // daily, weekly, monthly
                $table->unsignedTinyInteger('every')->default(1); // every n days, weeks or months (the interval)
                $table->json('weekdays')->nullable(); // weekly: ISO days 1 (Monday) … 7 (Sunday)
                $table->string('monthly_by', 8)->nullable(); // monthly: day, weekday
                $table->unsignedTinyInteger('month_day')->nullable(); // monthly by day: 1 … 31
                $table->tinyInteger('week_of_month')->nullable(); // monthly by weekday: 1 … 4, -1 = last
                $table->unsignedTinyInteger('weekday')->nullable(); // monthly by weekday: ISO day
                $table->date('starts_on'); // first day the rule counts from
                $table->date('ends_on')->nullable(); // until this day, or
                $table->unsignedSmallInteger('times')->nullable(); // this number of dates (with the first one)
                $table->foreignId('source_event_id')->nullable()->constrained('events')->nullOnDelete();
                $table->foreignId('created_by_id')->nullable()->constrained('people')->nullOnDelete();
                $table->timestamps();
            });
        }
        if (Schema::hasTable('events') && ! Schema::hasColumn('events', 'recurrence_id')) {
            Schema::table('events', function (Blueprint $table) {
                $table->foreignId('recurrence_id')->nullable()->constrained('event_recurrences')->nullOnDelete();
                $table->date('recurrence_date')->nullable();
                $table->index(['recurrence_id', 'recurrence_date']);
            });
        }
    }
};
