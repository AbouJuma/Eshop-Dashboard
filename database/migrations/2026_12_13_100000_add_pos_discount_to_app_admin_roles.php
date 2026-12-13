<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * New app permission "pos.discount" (type a discount in the app POS). The built-in "App Admin" role
 * means everything in the app, so it gets it; other roles get it when ticked on the portal.
 */
return new class extends Migration
{
    public function up()
    {
        foreach (DB::table('app_roles')->where('name', 'App Admin')->where('is_system', 1)->get() as $role) {
            $permissions = json_decode((string) $role->permissions, true) ?: [];
            if (! in_array('pos.discount', $permissions)) {
                $permissions[] = 'pos.discount';
                DB::table('app_roles')->where('id', $role->id)->update(['permissions' => json_encode(array_values($permissions))]);
            }
        }
    }

    public function down()
    {
        foreach (DB::table('app_roles')->get() as $role) {
            $permissions = json_decode((string) $role->permissions, true) ?: [];
            if (in_array('pos.discount', $permissions)) {
                DB::table('app_roles')->where('id', $role->id)
                    ->update(['permissions' => json_encode(array_values(array_diff($permissions, ['pos.discount'])))]);
            }
        }
    }
};
