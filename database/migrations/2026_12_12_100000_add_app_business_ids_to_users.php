<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Extra businesses an app account may work with in the mobile app (besides its own business),
 * ticked on the portal's app account form. Portal admins see every business without it.
 */
return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('users', 'app_business_ids')) {
            Schema::table('users', function (Blueprint $table) {
                $table->text('app_business_ids')->nullable()->after('app_role_id');
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('users', 'app_business_ids')) {
            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('app_business_ids');
            });
        }
    }
};
