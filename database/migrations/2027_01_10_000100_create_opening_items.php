<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * The opening of the open items (R21, R47, R36; 0.33.0). When the accounting starts, Kasmin records for every document from
 * before the start – invoices, credit notes, payments, refunds, expense claims – how it would have been booked (its start
 * state). The open items of these lines (receivables, credits, unclear payments, expenses to pay back) are the opening
 * booking; all lines together are what counts as "already booked" for the document, so a later change (a payment that
 * becomes a credit, a claim that is paid out) is booked from there on the day it happens.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('opening_items')) {
            return;
        }
        Schema::create('opening_items', function (Blueprint $table) {
            $table->id();
            $table->string('source_type', 40);
            $table->unsignedBigInteger('source_id');
            $table->foreignId('account_id')->constrained()->restrictOnDelete();
            $table->foreignId('person_id')->nullable()->constrained('people')->nullOnDelete();
            $table->foreignId('cost_center_id')->nullable()->constrained()->nullOnDelete();
            $table->bigInteger('cents'); // debit positive, credit negative
            $table->string('text', 250)->nullable();
            $table->timestamp('created_at')->nullable();
            $table->index(['source_type', 'source_id']);
        });
    }
};
