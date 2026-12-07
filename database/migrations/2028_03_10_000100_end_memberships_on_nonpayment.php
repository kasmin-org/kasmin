<?php

use App\Support\Install\AfterMigrations;
use App\Support\Install\MailTemplateDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Package 18: a membership whose fee is not paid ends – some days after the last reminder of the invoice (per membership type,
 * nonpayment_end_days), with the approval of the approvers (automation "End memberships on non-payment"), a mail to the member or
 * its legal guardians (standard template "Membership ended on non-payment") and a summary to the administrators.
 *
 * Existing types get no days (null = off): the update ends nothing. Only when an administrator enters the days for a type does
 * the automation propose anything, and then always for approval first. 152B: invoices.fee_waived – a membership fee cancelled
 * as waived. A second run finds everything in place.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('membership_types') && ! Schema::hasColumn('membership_types', 'nonpayment_end_days')) {
            Schema::table('membership_types', function (Blueprint $table) {
                $table->unsignedSmallInteger('nonpayment_end_days')->nullable();
            });
        }
        // 152B: a cancelled invoice of a membership fee can waive the fee – its period counts as paid and is not invoiced again.
        if (Schema::hasTable('invoices') && ! Schema::hasColumn('invoices', 'fee_waived')) {
            Schema::table('invoices', function (Blueprint $table) {
                $table->boolean('fee_waived')->default(false);
            });
        }
        AfterMigrations::automations('membership_nonpayment');
        AfterMigrations::request(MailTemplateDefaults::class);
    }
};
