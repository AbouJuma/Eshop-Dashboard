<?php

namespace App\Console\Commands;

use App\Http\Controllers\Api\Admin\PosAdminController;
use App\Http\Middleware\MobileAdmin;
use App\User;
use Illuminate\Console\Command;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Read-only: why does the app POS show (or not show) products for a user?
 * For each branch the user can sell from, counts the branch's products step by step through
 * the POS filters, then calls the real POS endpoint. Changes nothing.
 *
 *   php artisan dadis:pos-check <username>
 */
class PosCheck extends Command
{
    protected $signature = 'dadis:pos-check {username}';

    protected $description = 'Show why the app POS lists (or does not list) products at each branch for a user (read only)';

    public function handle(PosAdminController $pos)
    {
        $user = User::where('username', $this->argument('username'))->first();
        if (! $user) {
            $this->error('No user with that username.');

            return 1;
        }
        $permissions = MobileAdmin::permissions($user);
        $this->line("User {$user->id} {$user->username}: business ".json_encode($user->business_id)
            .', status '.$user->status.', app role '.json_encode($user->app_role_id)
            .', POS permission: '.($permissions === null ? 'no app access' : (in_array('pos.sell', $permissions) ? 'yes' : 'no')));
        $this->line('Products per business: '.DB::table('products')->selectRaw('business_id, count(*) n')->groupBy('business_id')
            ->get()->map(fn ($r) => "business {$r->business_id}: {$r->n}")->implode(', '));

        $request = Request::create('/api/admin/pos/locations', 'GET');
        $request->setUserResolver(fn () => $user);
        $locations = $pos->locations($request)->getData(true)['data']['locations'];
        if (! $locations) {
            $this->warn('The user has no branch to sell from (no active branch of business '.json_encode($user->business_id).').');
        }

        $rows = [];
        foreach ($locations as $l) {
            $base = DB::table('products as p')->join('product_locations as pl', 'pl.product_id', '=', 'p.id')
                ->where('pl.location_id', $l['id']);
            $count = fn ($q) => (clone $q)->distinct()->count('p.id');
            $assigned = $count($base);
            $sameBusiness = $count((clone $base)->where('p.business_id', $user->business_id));
            $active = $count((clone $base)->where('p.business_id', $user->business_id)->where('p.is_inactive', 0));
            $forSale = $count((clone $base)->where('p.business_id', $user->business_id)->where('p.is_inactive', 0)->where('p.not_for_selling', 0));
            $types = (clone $base)->where('p.business_id', $user->business_id)->selectRaw('p.type, count(distinct p.id) n')->groupBy('p.type')
                ->get()->map(fn ($r) => json_encode($r->type).":{$r->n}")->implode(' ');

            $productsRequest = Request::create('/api/admin/pos/products', 'GET', ['location_id' => $l['id']]);
            $productsRequest->setUserResolver(fn () => $user);
            try {
                $pos_count = count($pos->products($productsRequest)->getData(true)['data']);
            } catch (\Throwable $e) {
                $pos_count = 'ERROR: '.$e->getMessage();
            }
            $rows[] = [$l['id'], $l['name'], $assigned, $sameBusiness, $active, $forSale, $types, $pos_count];
        }
        $this->table(['Branch', 'Name', 'Assigned', 'Same business', 'Active', 'For sale', 'Types', 'POS shows'], $rows);

        return 0;
    }
}
