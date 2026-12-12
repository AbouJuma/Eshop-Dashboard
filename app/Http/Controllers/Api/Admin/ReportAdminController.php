<?php

namespace App\Http\Controllers\Api\Admin;

use App\Http\Controllers\Controller;
use App\Http\Middleware\MobileAdmin;
use App\Models\Car;
use App\Models\CarMaintenance;
use App\Transaction;
use App\Utils\TransactionUtil;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

/**
 * Sales and service summaries for the app (businesses shown in the app, optional date_from / date_to).
 * Sales: every final sale of those businesses, portal and app POS alike (same figures as the portal).
 * Services: car service records.
 */
class ReportAdminController extends Controller
{
    public function __construct(private TransactionUtil $transactionUtil)
    {
    }

    public function index(Request $request)
    {
        $request->validate([
            'date_from' => 'nullable|date',
            'date_to' => 'nullable|date',
            'location_id' => 'nullable|integer',
        ]);
        $businesses = MobileAdmin::scope($request);

        return response()->json([
            'success' => true,
            'data' => [
                'range' => ['date_from' => $request->date_from, 'date_to' => $request->date_to],
                'sales' => $this->sales($request, $businesses),
                'services' => $this->services($request, $businesses),
            ],
        ]);
    }

    /** Sales figures (also used for a user's own sales: $userId). */
    public function sales(Request $request, array $businesses, ?int $userId = null): array
    {
        $sells = function (string $type = 'sell') use ($request, $businesses, $userId) {
            $q = Transaction::whereIn('transactions.business_id', $businesses)
                ->where('transactions.type', $type)->where('transactions.status', 'final');
            $this->range($request, $q, 'transactions.transaction_date');
            if ($request->filled('location_id')) {
                $q->where('transactions.location_id', $request->location_id);
            }
            if ($userId) {
                $q->where('transactions.created_by', $userId);
            }

            return $q;
        };
        $paid = '(SELECT COALESCE(SUM(IF(tp.is_return = 1, -1 * tp.amount, tp.amount)), 0) FROM transaction_payments AS tp WHERE tp.transaction_id = transactions.id)';

        $totals = $sells()->selectRaw("COUNT(*) AS sales, COALESCE(SUM(final_total), 0) AS total, COALESCE(SUM($paid), 0) AS paid")->first();
        $app = (float) $sells()->where('transactions.source', 'app_pos')->sum('final_total');
        $returns = (float) $sells('sell_return')->sum('final_total');

        // profit worked out like the portal (TransactionUtil::getGrossProfit)
        $profit = DB::table('transaction_sell_lines')
            ->join('transactions', 'transaction_sell_lines.transaction_id', '=', 'transactions.id')
            ->leftJoin('transaction_sell_lines_purchase_lines as TSPL', 'transaction_sell_lines.id', '=', 'TSPL.sell_line_id')
            ->leftJoin('purchase_lines as PL', 'TSPL.purchase_line_id', '=', 'PL.id')
            ->join('products as P', 'transaction_sell_lines.product_id', '=', 'P.id')
            ->whereIn('transactions.business_id', $businesses)
            ->where('transactions.type', 'sell')->where('transactions.status', 'final')
            ->where('transaction_sell_lines.children_type', '!=', 'combo');
        $this->range($request, $profit, 'transactions.transaction_date');
        if ($request->filled('location_id')) {
            $profit->where('transactions.location_id', $request->location_id);
        }
        if ($userId) {
            $profit->where('transactions.created_by', $userId);
        }
        $profit = (float) $profit->selectRaw('SUM(IF(TSPL.id IS NULL AND P.type="combo", (
            SELECT SUM((tspl2.quantity - tspl2.qty_returned) * (tsl.unit_price_inc_tax - pl2.purchase_price_inc_tax))
                FROM transaction_sell_lines AS tsl
                JOIN transaction_sell_lines_purchase_lines AS tspl2 ON tsl.id = tspl2.sell_line_id
                JOIN purchase_lines AS pl2 ON tspl2.purchase_line_id = pl2.id
                WHERE tsl.parent_sell_line_id = transaction_sell_lines.id),
            IF(P.enable_stock = 0, (transaction_sell_lines.quantity - transaction_sell_lines.quantity_returned) * transaction_sell_lines.unit_price_inc_tax,
               (TSPL.quantity - TSPL.qty_returned) * (transaction_sell_lines.unit_price_inc_tax - PL.purchase_price_inc_tax)))) AS p')->value('p');

        $byBranch = $sells()->join('business_locations as bl', 'transactions.location_id', '=', 'bl.id')
            ->groupBy('transactions.location_id', 'bl.name')
            ->selectRaw('transactions.location_id AS id, bl.name, COUNT(*) AS sales, SUM(final_total) AS total')
            ->orderByDesc('total')->get()
            ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'sales' => (int) $r->sales, 'total' => round((float) $r->total, 2)]);

        $methods = $this->methodNames($businesses);
        $byMethod = DB::table('transaction_payments as tp')
            ->joinSub($sells()->select('transactions.id'), 's', 's.id', '=', 'tp.transaction_id')
            ->groupBy('tp.method')
            ->selectRaw('tp.method, SUM(IF(tp.is_return = 1, -1 * tp.amount, tp.amount)) AS total')
            ->orderByDesc('total')->get()
            ->map(fn ($r) => ['method' => $r->method, 'name' => $methods[$r->method] ?? ucwords(str_replace('_', ' ', (string) $r->method)), 'total' => round((float) $r->total, 2)])
            ->values();

        $topProducts = DB::table('transaction_sell_lines as l')
            ->joinSub($sells()->select('transactions.id'), 's', 's.id', '=', 'l.transaction_id')
            ->join('products as p', 'l.product_id', '=', 'p.id')
            ->whereNull('l.parent_sell_line_id')
            ->groupBy('l.product_id', 'p.name')
            ->selectRaw('l.product_id AS id, p.name, SUM(l.quantity - l.quantity_returned) AS quantity, SUM((l.quantity - l.quantity_returned) * l.unit_price_inc_tax) AS total')
            ->orderByDesc('total')->limit(10)->get()
            ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name, 'quantity' => round((float) $r->quantity, 2), 'total' => round((float) $r->total, 2)]);

        $bySeller = $userId ? collect() : $sells()->leftJoin('users as u', 'transactions.created_by', '=', 'u.id')
            ->groupBy('transactions.created_by', 'u.first_name', 'u.last_name')
            ->selectRaw("transactions.created_by AS id, TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) AS name, COUNT(*) AS sales, SUM(final_total) AS total")
            ->orderByDesc('total')->limit(10)->get()
            ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name ?: 'Unknown', 'sales' => (int) $r->sales, 'total' => round((float) $r->total, 2)]);

        $byDay = $this->byDay($request, $sells(), 'transactions.transaction_date', 'SUM(final_total)');

        $todayTotal = $this->unranged($businesses, $userId, $request)->whereDate('transaction_date', today())->sum('final_total');
        $monthTotal = $this->unranged($businesses, $userId, $request)->where('transaction_date', '>=', now()->startOfMonth())->sum('final_total');

        $total = (float) $totals->total;
        $paidTotal = (float) $totals->paid;

        return [
            'sales' => (int) $totals->sales,
            'total' => round($total, 2),
            'paid' => round($paidTotal, 2),
            'due' => round(max($total - $paidTotal, 0), 2),
            'returns' => round($returns, 2),
            'profit' => round($profit, 2),
            'average' => $totals->sales ? round($total / $totals->sales, 2) : 0,
            'from_app' => round($app, 2),
            'today' => round((float) $todayTotal, 2),
            'this_month' => round((float) $monthTotal, 2),
            'by_branch' => $byBranch,
            'by_method' => $byMethod,
            'top_products' => $topProducts,
            'by_seller' => $bySeller,
            'by_day' => $byDay,
        ];
    }

    /** Car service figures (also used for a user's own records: $userId). */
    public function services(Request $request, array $businesses, ?int $userId = null): array
    {
        $records = function () use ($request, $businesses, $userId) {
            $q = CarMaintenance::whereIn('car_maintenances.business_id', $businesses);
            $this->range($request, $q, 'car_maintenances.service_date');
            if ($userId) {
                $q->where('car_maintenances.created_by', $userId);
            }

            return $q;
        };

        $totals = $records()->selectRaw('COUNT(*) AS records, COALESCE(SUM(cost), 0) AS value, COUNT(DISTINCT car_id) AS cars, SUM(thanked_at IS NOT NULL) AS thanked')->first();

        $byType = $records()->groupBy('service_type')
            ->selectRaw('service_type, COUNT(*) AS records, SUM(cost) AS value')->orderByDesc('records')->get()
            ->map(fn ($r) => [
                'type' => $r->service_type,
                'name' => CarMaintenance::TYPES[$r->service_type] ?? ucwords(str_replace('_', ' ', (string) $r->service_type)),
                'records' => (int) $r->records,
                'value' => round((float) $r->value, 2),
            ])->values();

        $byStaff = $userId ? collect() : $records()->leftJoin('users as u', 'car_maintenances.created_by', '=', 'u.id')
            ->groupBy('car_maintenances.created_by', 'u.first_name', 'u.last_name')
            ->selectRaw("car_maintenances.created_by AS id, TRIM(CONCAT(COALESCE(u.first_name, ''), ' ', COALESCE(u.last_name, ''))) AS name, COUNT(*) AS records, SUM(cost) AS value")
            ->orderByDesc('records')->limit(10)->get()
            ->map(fn ($r) => ['id' => $r->id, 'name' => $r->name ?: 'Unknown', 'records' => (int) $r->records, 'value' => round((float) $r->value, 2)]);

        $newCars = Car::whereIn('business_id', $businesses);
        $this->range($request, $newCars, 'created_at');

        // next service: from each car's latest record only (older records' dates are out of date)
        $latest = CarMaintenance::whereIn('car_maintenances.business_id', $businesses)
            ->whereIn('car_maintenances.id', fn ($q) => $q->from('car_maintenances')->whereIn('business_id', $businesses)->selectRaw('MAX(id)')->groupBy('car_id'))
            ->whereNotNull('car_maintenances.next_service_date');
        $today = today();
        $overdue = (clone $latest)->where('next_service_date', '<', $today)->count();
        $dueSoon = (clone $latest)->whereBetween('next_service_date', [$today, $today->copy()->addDays(7)])->count();
        $upcoming = (clone $latest)->join('cars as c', 'car_maintenances.car_id', '=', 'c.id')
            ->where('next_service_date', '<=', $today->copy()->addDays(7))
            ->where('next_service_date', '>=', $today->copy()->subDays(60))
            ->orderBy('next_service_date')->limit(20)
            ->get(['car_maintenances.id', 'car_maintenances.car_id', 'car_maintenances.next_service_date', 'car_maintenances.service_type', 'c.car_plate_number', 'c.owner_name', 'c.owner_phone'])
            ->map(fn ($r) => [
                'id' => $r->id,
                'car_id' => $r->car_id,
                'plate' => $r->car_plate_number,
                'owner' => $r->owner_name,
                'phone' => $r->owner_phone,
                'date' => optional($r->next_service_date)->format('Y-m-d'),
                'overdue' => $r->next_service_date && $r->next_service_date->lt($today),
            ]);

        $monthStart = now()->startOfMonth();
        $month = CarMaintenance::whereIn('business_id', $businesses)->where('service_date', '>=', $monthStart);
        if ($userId) {
            $month->where('created_by', $userId);
        }
        $month = $month->selectRaw('COUNT(*) AS records, COALESCE(SUM(cost), 0) AS value')->first();

        return [
            'records' => (int) $totals->records,
            'value' => round((float) $totals->value, 2),
            'cars' => (int) $totals->cars,
            'new_cars' => $userId ? null : $newCars->count(),
            'thanked' => (int) $totals->thanked,
            'average' => $totals->records ? round($totals->value / $totals->records, 2) : 0,
            'this_month' => (int) $month->records,
            'value_this_month' => round((float) $month->value, 2),
            'overdue' => $overdue,
            'due_soon' => $dueSoon,
            'upcoming' => $upcoming,
            'by_type' => $byType,
            'by_staff' => $byStaff,
            'by_day' => $this->byDay($request, $records(), 'car_maintenances.service_date', 'SUM(cost)'),
        ];
    }

    private function range(Request $request, $query, string $column)
    {
        if ($request->filled('date_from')) {
            $query->whereDate($column, '>=', $request->date_from);
        }
        if ($request->filled('date_to')) {
            $query->whereDate($column, '<=', $request->date_to);
        }

        return $query;
    }

    private function unranged(array $businesses, ?int $userId, Request $request)
    {
        $q = Transaction::whereIn('business_id', $businesses)->where('type', 'sell')->where('status', 'final');
        if ($request->filled('location_id')) {
            $q->where('location_id', $request->location_id);
        }
        if ($userId) {
            $q->where('created_by', $userId);
        }

        return $q;
    }

    /** Count and amount per day (the last 31 days of the period; the last 14 days without one). */
    private function byDay(Request $request, $query, string $column, string $amount): array
    {
        $to = $request->filled('date_to') ? \Carbon\Carbon::parse($request->date_to)->min(today()) : today();
        $from = $request->filled('date_from') ? \Carbon\Carbon::parse($request->date_from) : $to->copy()->subDays(13);
        if ($from->diffInDays($to) > 30) {
            $from = $to->copy()->subDays(30);
        }
        $rows = $query->whereDate($column, '>=', $from->toDateString())->whereDate($column, '<=', $to->toDateString())
            ->groupByRaw("DATE($column)")
            ->selectRaw("DATE($column) AS day, COUNT(*) AS n, COALESCE($amount, 0) AS amount")
            ->get()->keyBy('day');
        $days = [];
        for ($d = $from->copy()->startOfDay(); $d->lte($to); $d->addDay()) {
            $r = $rows->get($d->toDateString());
            $days[] = ['date' => $d->toDateString(), 'count' => (int) ($r->n ?? 0), 'amount' => round((float) ($r->amount ?? 0), 2)];
        }

        return $days;
    }

    /** method key => the name the business gave it. */
    private function methodNames(array $businesses): array
    {
        $names = [];
        foreach (array_reverse($businesses) as $id) { // the first business wins
            $names = $this->transactionUtil->payment_types(null, false, $id) + $names;
        }

        return $names;
    }
}
