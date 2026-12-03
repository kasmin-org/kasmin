<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Package 05 (review 0.43, G7): a notification at the bell can belong to something that is still open – an incomplete bank
 * import – and is removed when that is done. "ref" names it (a hash of the file, never bank data).
 */
return new class extends Migration
{
    public function up(): void
    {
        if (Schema::hasTable('notification_events') && ! Schema::hasColumn('notification_events', 'ref')) {
            Schema::table('notification_events', function (Blueprint $table) {
                $table->string('ref', 80)->nullable()->index();
            });
        }
    }
};
