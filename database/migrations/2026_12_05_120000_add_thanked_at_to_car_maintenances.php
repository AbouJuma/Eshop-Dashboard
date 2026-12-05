<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up()
    {
        if (! Schema::hasColumn('car_maintenances', 'thanked_at')) {
            Schema::table('car_maintenances', function (Blueprint $table) {
                $table->timestamp('thanked_at')->nullable()->after('cost');
            });
        }
    }

    public function down()
    {
        if (Schema::hasColumn('car_maintenances', 'thanked_at')) {
            Schema::table('car_maintenances', function (Blueprint $table) {
                $table->dropColumn('thanked_at');
            });
        }
    }
};
