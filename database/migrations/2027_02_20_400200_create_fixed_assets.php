<?php

use App\Support\Accounting\AccountingDefaults;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
 * Fixed assets and depreciation (Anlagen und Abschreibungen, 0.33.0): the register of things the organisation uses for
 * several years (tents, a projector, a trailer), depreciated by months at the closing of every period, disposed of or
 * sold. The system accounts "Equipment (fixed assets)", "Depreciation", "Book value of disposed assets" and "Income
 * from the sale of assets" are added to existing charts in the language of the installation; an account of the user
 * with exactly the standard name and type becomes the system account instead.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('fixed_assets')) {
            Schema::create('fixed_assets', function (Blueprint $table) {
                $table->id();
                $table->string('name', 120);
                $table->date('acquired_on');
                $table->bigInteger('cost_cents');
                $table->unsignedSmallInteger('useful_life_years');
                $table->foreignId('account_id')->constrained()->restrictOnDelete(); // the asset account
                $table->foreignId('depreciation_account_id')->constrained('accounts')->restrictOnDelete(); // the expense account
                $table->foreignId('cost_center_id')->nullable()->constrained()->nullOnDelete();
                $table->foreignId('supplier_invoice_id')->nullable()->constrained()->nullOnDelete();
                $table->string('acquisition', 8)->default('existing'); // invoice, booking (typed by Kasmin from the form), existing (booked otherwise)
                $table->unsignedBigInteger('acquisition_entry_id')->nullable(); // the booking Kasmin typed in for the acquisition
                $table->bigInteger('opening_value_cents')->nullable(); // book value on the first day of the accounting (bought before)
                $table->date('disposed_on')->nullable();
                $table->bigInteger('disposal_proceeds_cents')->nullable();
                $table->foreignId('disposal_account_id')->nullable()->constrained('accounts')->nullOnDelete();
                $table->text('disposal_note')->nullable();
                $table->text('note')->nullable();
                $table->foreignId('created_by_id')->nullable()->constrained('users')->nullOnDelete();
                $table->timestamps();
                $table->index(['disposed_on', 'acquired_on']);
            });
        }
        if (Schema::hasTable('accounts')) {
            foreach (['fixed_assets' => 'asset', 'depreciation' => 'expense', 'asset_disposals' => 'expense', 'asset_sales' => 'income'] as $key => $type) {
                $this->adopt($key, $type);
            }
            AccountingDefaults::install();
        }
    }

    /** An account of the user with the standard name (in either language) and the type becomes the system account. */
    private function adopt(string $key, string $type): void
    {
        if (DB::table('accounts')->where('system_key', $key)->exists()) {
            return;
        }
        $names = [trans('accounting.defaults.accounts.'.$key, [], 'de'), trans('accounting.defaults.accounts.'.$key, [], 'en')];
        $id = DB::table('accounts')->whereNull('system_key')->where('type', $type)->whereNull('money')->whereIn('name', $names)->orderBy('id')->value('id');
        if ($id !== null) {
            DB::table('accounts')->where('id', $id)->update(['system_key' => $key, 'updated_at' => now()]);
        }
    }
};
