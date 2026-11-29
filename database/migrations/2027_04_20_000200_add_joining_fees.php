<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Joining fee and the fee of the year of joining (0.34, V18). A membership type has a joining fee (once or in yearly
 * instalments) and a rule for the fee of the first year (full, a share from a day of the year, or by months). A membership
 * takes the joining fee of its type when it is added, so changing the type later does not change what a member already
 * owes; memberships that exist before this version owe none. Upgrade-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        $columns = [
            'joining_fee_cents' => fn (Blueprint $t) => $t->unsignedInteger('joining_fee_cents')->default(0),
            'joining_fee_installments' => fn (Blueprint $t) => $t->unsignedTinyInteger('joining_fee_installments')->default(1),
            'first_year' => fn (Blueprint $t) => $t->string('first_year', 10)->default('full'), // full, cutoff, monthly
            'first_year_from' => fn (Blueprint $t) => $t->string('first_year_from', 5)->default('07-01'), // MM-DD
            'first_year_percent' => fn (Blueprint $t) => $t->unsignedTinyInteger('first_year_percent')->default(50),
        ];
        foreach ($columns as $column => $add) {
            if (! Schema::hasColumn('membership_types', $column)) {
                Schema::table('membership_types', fn (Blueprint $table) => $add($table));
            }
        }
        foreach (['joining_fee_cents' => $columns['joining_fee_cents'], 'joining_fee_installments' => $columns['joining_fee_installments']] as $column => $add) {
            if (! Schema::hasColumn('memberships', $column)) {
                Schema::table('memberships', fn (Blueprint $table) => $add($table));
            }
        }
    }
};
