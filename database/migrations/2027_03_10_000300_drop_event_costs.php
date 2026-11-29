<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\Schema;

/*
 * BREAKING (0.33, R10 B): the list of costs of an event is gone. The statistics of an event take its costs from the
 * bookings that name it (the field "event" of the lines) – only while the accounting is used; plans are the budget per
 * account. The rows of the list are dropped with the table (no installation is in production yet).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::dropIfExists('event_costs');
    }
};
