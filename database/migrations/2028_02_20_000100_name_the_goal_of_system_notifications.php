<?php

use App\Support\System\NotificationTargets;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
 * Package 16: a system notification has a button that names its goal ("Open the proxy settings", "Save the key") instead of
 * "Learn more", and at most a small second link (the guide, or the system status). The open notifications stored before get
 * the links of their key (NotificationTargets); the warning "no request through Cloudflare" is resolved – no request at all is
 * no fault any more. A second run changes nothing new.
 */
return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('system_notifications')) {
            return;
        }
        if (! Schema::hasColumn('system_notifications', 'action')) {
            Schema::table('system_notifications', function (Blueprint $table) {
                $table->string('action', 64)->nullable()->after('url');
                $table->string('second_url')->nullable()->after('action');
                $table->string('second_action', 64)->nullable()->after('second_url');
            });
        }
        NotificationTargets::refresh();
    }
};
