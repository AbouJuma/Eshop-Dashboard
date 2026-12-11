<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The app POS (permission pos.sell): the built-in "App Admin" roles that already exist get it,
 * like every other app permission they have. Other roles are left to the portal admin.
 */
return new class extends Migration
{
    public function up()
    {
        foreach (DB::table('app_roles')->where('name', 'App Admin')->where('is_system', 1)->get() as $role) {
            $permissions = json_decode($role->permissions ?: '[]', true) ?: [];
            if (! in_array('pos.sell', $permissions)) {
                $permissions[] = 'pos.sell';
                DB::table('app_roles')->where('id', $role->id)->update(['permissions' => json_encode(array_values($permissions))]);
            }
        }
    }

    public function down()
    {
        foreach (DB::table('app_roles')->where('name', 'App Admin')->where('is_system', 1)->get() as $role) {
            $permissions = array_values(array_diff(json_decode($role->permissions ?: '[]', true) ?: [], ['pos.sell']));
            DB::table('app_roles')->where('id', $role->id)->update(['permissions' => json_encode($permissions)]);
        }
    }
};
