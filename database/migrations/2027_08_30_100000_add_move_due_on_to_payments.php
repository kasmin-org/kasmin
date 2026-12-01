<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * 0.42 (Q28): a move of the money of a payment (assigned, split, became a credit, booked elsewhere) that could not be
 * booked because its day had no open period keeps that day; once the period exists, the move is booked with it instead of
 * the day it is finally booked. Null while nothing waits.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('payments') || Schema::hasColumn('payments', 'move_due_on')) {
            return;
        }
        Schema::table('payments', fn (Blueprint $table) => $table->date('move_due_on')->nullable()->after('booked_text'));
    }
};
