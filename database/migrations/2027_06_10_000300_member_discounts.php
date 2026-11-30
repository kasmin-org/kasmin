<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Member discount per event and role (0.35, V5): an amount or a percentage of the price for everybody with a running membership
 * of a yearly type on the day of the registration. On the invoice it is a position of its own below its line, next to a sibling
 * or role discount (invoice_lines.member_discount_cents, negative on a credit note, and its text). Upgrade-only.
 */
return new class extends Migration
{
    public function up(): void
    {
        $add = function (string $table, string $column, Closure $definition): void {
            if (Schema::hasTable($table) && ! Schema::hasColumn($table, $column)) {
                Schema::table($table, fn (Blueprint $t) => $definition($t));
            }
        };
        $add('event_roles', 'member_discount_cents', fn (Blueprint $t) => $t->unsignedInteger('member_discount_cents')->default(0));
        $add('event_roles', 'member_discount_percent', fn (Blueprint $t) => $t->unsignedTinyInteger('member_discount_percent')->default(0)); // 0–100
        $add('invoice_lines', 'member_discount_cents', fn (Blueprint $t) => $t->integer('member_discount_cents')->default(0));
        $add('invoice_lines', 'member_discount_label', fn (Blueprint $t) => $t->string('member_discount_label', 200)->nullable());
    }
};
