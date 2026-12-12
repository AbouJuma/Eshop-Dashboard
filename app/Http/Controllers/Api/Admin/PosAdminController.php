<?php

namespace App\Http\Controllers\Api\Admin;

use App\Business;
use App\BusinessLocation;
use App\Contact;
use App\Http\Controllers\Controller;
use App\Http\Middleware\MobileAdmin;
use App\Transaction;
use App\Utils\ContactUtil;
use App\Utils\ProductUtil;
use App\Utils\TransactionUtil;
use App\Variation;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Point of sale in the mobile app (permission pos.sell).
 * A sale is saved exactly like a portal sale (same invoice numbers per branch, stock taken from the
 * chosen branch, payment lines, purchase mapping), so it shows in the portal's sales, stock and reports.
 */
class PosAdminController extends Controller
{
    private $transactionUtil;
    private $productUtil;
    private $contactUtil;

    public function __construct(TransactionUtil $transactionUtil, ProductUtil $productUtil, ContactUtil $contactUtil)
    {
        $this->transactionUtil = $transactionUtil;
        $this->productUtil = $productUtil;
        $this->contactUtil = $contactUtil;
    }

    /** Branches the user may sell from, with their payment methods, and the walk-in customer. */
    public function locations(Request $request)
    {
        $user = $request->user();
        $names = Business::pluck('name', 'id');
        $walkIns = [];
        $walkInOf = function ($businessId) use (&$walkIns) {
            if (! array_key_exists($businessId, $walkIns)) {
                $c = $this->walkInCustomer($businessId);
                $walkIns[$businessId] = $c ? ['id' => $c->id, 'name' => $c->name] : null;
            }

            return $walkIns[$businessId];
        };

        $permitted = $this->permittedLocations($request);
        $locations = $permitted->map(fn ($l) => [
            'id' => $l->id,
            'name' => $l->name,
            'business_id' => (int) $l->business_id,
            'business_name' => $names[$l->business_id] ?? null,
            'walk_in_customer' => $walkInOf($l->business_id),
            'address' => collect([$l->landmark, $l->city])->filter()->implode(', ') ?: null,
            'phone' => $l->mobile,
            'payment_methods' => collect($this->paymentMethods($l))
                ->map(fn ($label, $key) => ['key' => $key, 'label' => $label])->values(),
        ])->values();

        return response()->json(['success' => true, 'data' => [
            'locations' => $locations,
            // the user's own business first (older app versions read only this one)
            'walk_in_customer' => $walkInOf($permitted->contains('business_id', $user->business_id) ? $user->business_id : optional($permitted->first())->business_id),
            'currency' => 'TZS',
        ]]);
    }

    /** Everything that can be sold at a branch: one row per variation, with price and stock there. */
    public function products(Request $request)
    {
        $request->validate(['location_id' => 'required|integer']);
        $location = $this->location($request, $request->location_id);
        $businessId = $location->business_id;

        $query = Variation::join('products as p', 'variations.product_id', '=', 'p.id')
            ->join('product_variations as pv', 'variations.product_variation_id', '=', 'pv.id')
            ->join('product_locations as pl', fn ($j) => $j->on('pl.product_id', '=', 'p.id')->where('pl.location_id', $location->id))
            ->leftJoin('variation_location_details as vld', fn ($j) => $j->on('vld.variation_id', '=', 'variations.id')->where('vld.location_id', $location->id))
            ->leftJoin('categories as c', 'p.category_id', '=', 'c.id')
            ->leftJoin('units as u', 'p.unit_id', '=', 'u.id')
            ->where('p.business_id', $businessId)
            ->where('p.is_inactive', 0)
            ->where('p.not_for_selling', 0)
            ->whereIn('p.type', ['single', 'variable'])
            ->whereNull('variations.deleted_at');

        if ($request->filled('search')) {
            $search = '%'.$request->search.'%';
            $query->where(fn ($q) => $q->where('p.name', 'like', $search)->orWhere('p.sku', 'like', $search)->orWhere('variations.sub_sku', 'like', $search));
        }

        $rows = $query->orderBy('p.name')->orderBy('variations.id')->get([
            'variations.id as variation_id', 'p.id as product_id', 'p.name as product_name', 'p.type', 'variations.name as variation_name',
            'pv.name as variation_group', 'variations.sub_sku as sku', 'p.enable_stock', 'vld.qty_available', 'c.id as category_id',
            'c.name as category', 'u.short_name as unit', 'p.image', 'variations.sell_price_inc_tax',
        ]);

        $data = $rows->map(fn ($r) => [
            'variation_id' => $r->variation_id,
            'product_id' => $r->product_id,
            'name' => $r->type === 'variable' && $r->variation_name !== 'DUMMY' ? $r->product_name.' - '.$r->variation_name : $r->product_name,
            'sku' => $r->sku,
            'category_id' => $r->category_id,
            'category' => $r->category,
            'unit' => $r->unit,
            'price' => round((float) $r->sell_price_inc_tax, 2),
            'stock' => $r->enable_stock ? round((float) $r->qty_available, 2) : null,
            'image_url' => $r->image ? asset('uploads/img/'.rawurlencode($r->image)) : null,
        ]);

        return response()->json(['success' => true, 'data' => $data, 'location_id' => $location->id]);
    }

    /** Customers to pick from (name or phone). */
    public function customers(Request $request)
    {
        $businesses = $request->filled('location_id')
            ? [$this->location($request, $request->location_id)->business_id]
            : MobileAdmin::scope($request);
        $query = Contact::whereIn('business_id', $businesses)
            ->whereIn('type', ['customer', 'both'])
            ->where('contact_status', 'active');
        if ($request->filled('search')) {
            $search = '%'.$request->search.'%';
            $query->where(fn ($q) => $q->where('name', 'like', $search)->orWhere('mobile', 'like', $search)
                ->orWhere('supplier_business_name', 'like', $search));
        }

        return response()->json(['success' => true, 'data' => $query->orderByDesc('is_default')->orderBy('name')->limit(30)
            ->get(['id', 'name', 'mobile', 'is_default'])]);
    }

    /** Sales made in the app, newest first (own sales; everyone's with the dashboard permission). */
    public function index(Request $request)
    {
        $query = Transaction::whereIn('business_id', MobileAdmin::scope($request))
            ->where('type', 'sell')->where('status', 'final')->where('source', 'app_pos')
            ->with(['contact', 'location', 'sales_person', 'sell_lines.variations.product', 'payment_lines']);
        if (! in_array('dashboard.view', MobileAdmin::permissions($request->user()))) {
            $query->where('created_by', $request->user()->id);
        }
        if ($request->filled('location_id')) {
            $query->where('location_id', $request->location_id);
        }
        $sales = $query->orderByDesc('id')->paginate(min(max((int) $request->input('per_page', 20), 1), 100));
        $sales->getCollection()->transform(fn ($t) => $this->salePayload($t));

        return response()->json(['success' => true] + $sales->toArray());
    }

    public function show(Request $request, $id)
    {
        $sale = Transaction::whereIn('business_id', MobileAdmin::businessIds($request->user()))->where('type', 'sell')
            ->with(['contact', 'location', 'sales_person', 'sell_lines.variations.product', 'payment_lines'])->findOrFail($id);

        return response()->json(['success' => true, 'data' => $this->salePayload($sale)]);
    }

    /**
     * Make a sale. items: [{variation_id, quantity}], prices come from the branch's price list.
     * Pay: method + amount given by the customer (change is worked out); less than the total = credit
     * sale, allowed only for a named customer.
     */
    public function store(Request $request)
    {
        $request->validate([
            'location_id' => 'required|integer',
            'items' => 'required|array|min:1|max:200',
            'items.*.variation_id' => 'required|integer',
            'items.*.quantity' => 'required|numeric|min:0.01|max:100000',
            'contact_id' => 'nullable|integer',
            'customer_name' => 'nullable|string|max:150',
            'customer_phone' => 'nullable|string|max:30',
            'discount' => 'nullable|numeric|min:0',
            'payment_method' => 'required|string|max:30',
            'amount_paid' => 'required|numeric|min:0',
            'payment_reference' => 'nullable|string|max:100',
            'note' => 'nullable|string|max:500',
            'sold_at' => 'nullable|date', // when the sale was made on the phone (sales made offline are sent later)
        ]);

        // a sale made offline keeps its own time: never in the future, at most 30 days back
        $soldAt = now();
        if ($request->filled('sold_at')) {
            $at = \Carbon\Carbon::parse($request->sold_at)->setTimezone(config('app.timezone'));
            if ($at->lt($soldAt) && $at->gt(now()->subDays(30))) {
                $soldAt = $at;
            }
        }

        $user = $request->user();
        $location = $this->location($request, $request->location_id);
        // the sale belongs to the business that owns the branch (its stock, invoice numbers, customers)
        $businessId = $location->business_id;
        $methods = $this->paymentMethods($location);
        if (! array_key_exists($request->payment_method, $methods)) {
            throw ValidationException::withMessages(['payment_method' => 'This payment method is not available at '.$location->name.'.']);
        }

        // the same item twice in the cart counts as one line
        $quantities = [];
        foreach ($request->items as $item) {
            $quantities[(int) $item['variation_id']] = ($quantities[(int) $item['variation_id']] ?? 0) + (float) $item['quantity'];
        }

        $variations = Variation::with('product')->whereIn('id', array_keys($quantities))->get()->keyBy('id');
        $business = Business::find($businessId);
        $posSettings = empty($business->pos_settings) ? [] : (is_array($business->pos_settings) ? $business->pos_settings : json_decode($business->pos_settings, true));
        $overselling = ! empty($posSettings['allow_overselling']);

        $products = [];
        $subtotal = 0;
        foreach ($quantities as $variationId => $qty) {
            $v = $variations->get($variationId);
            $product = $v ? $v->product : null;
            if (! $product || $product->business_id != $businessId || $product->is_inactive || $product->not_for_selling
                || ! DB::table('product_locations')->where('product_id', $product->id)->where('location_id', $location->id)->exists()) {
                throw ValidationException::withMessages(['items' => 'An item in the cart is not sold at '.$location->name.'. Refresh the products.']);
            }
            if ($product->enable_stock && ! $overselling) {
                $available = (float) DB::table('variation_location_details')->where('variation_id', $v->id)->where('location_id', $location->id)->value('qty_available');
                if ($qty > $available) {
                    throw ValidationException::withMessages(['items' => $product->name.': only '.(0 + round($available, 2)).' left at '.$location->name.'.']);
                }
            }
            $priceIncTax = (float) $v->sell_price_inc_tax;
            $priceExTax = (float) $v->default_sell_price;
            $products[] = [
                'product_id' => $product->id,
                'variation_id' => $v->id,
                'quantity' => $qty,
                'unit_price' => $priceExTax,
                'unit_price_inc_tax' => $priceIncTax,
                'item_tax' => max($priceIncTax - $priceExTax, 0),
                'tax_id' => $product->tax,
                'enable_stock' => $product->enable_stock,
                'product_type' => $product->type,
                'line_discount_type' => 'fixed',
                'line_discount_amount' => 0,
            ];
            $subtotal += $priceIncTax * $qty;
        }

        $discount = min((float) $request->input('discount', 0), $subtotal);
        $total = round($subtotal - $discount, 2);
        $paid = (float) $request->amount_paid;
        $change = max(round($paid - $total, 2), 0);

        $contact = $this->contact($request, $businessId, $user->id);
        $walkIn = $this->walkInCustomer($businessId);
        if ($paid < $total && (! $contact || ($walkIn && $contact->id == $walkIn->id))) {
            throw ValidationException::withMessages(['amount_paid' => 'Paid less than the total: choose or add the customer so the balance is owed by them.']);
        }
        $contact = $contact ?: $walkIn;
        if (! $contact) {
            throw ValidationException::withMessages(['contact_id' => 'There is no walk-in customer on the portal. Choose a customer.']);
        }

        DB::beginTransaction();
        try {
            $input = [
                'type' => 'sell',
                'status' => 'final',
                'location_id' => $location->id,
                'contact_id' => $contact->id,
                'transaction_date' => $soldAt,
                'discount_type' => 'fixed',
                'discount_amount' => $discount,
                'final_total' => $total,
                'tax_rate_id' => null,
                'is_direct_sale' => 1, // no cash register on the phone (portal POS needs one)
                'is_created_from_api' => 1,
                'source' => 'app_pos',
                'commission_agent' => null,
                'sale_note' => $request->note,
                'staff_note' => 'Sold in the mobile app by '.trim($user->first_name.' '.$user->last_name),
                'customer_group_id' => optional($this->contactUtil->getCustomerGroup($businessId, $contact->id))->id,
            ];
            $invoiceTotal = ['total_before_tax' => $subtotal, 'tax' => 0];
            $transaction = $this->transactionUtil->createSellTransaction($businessId, $input, $invoiceTotal, $user->id, false);
            $this->transactionUtil->createOrUpdateSellLines($transaction, $products, $location->id, false, null, [], false);

            if ($paid > 0) {
                $this->transactionUtil->createOrUpdatePaymentLines($transaction, [[
                    'amount' => min($paid, $total),
                    'method' => $request->payment_method,
                    'paid_on' => $soldAt->toDateTimeString(),
                    'note' => $request->input('payment_reference'),
                    // read by the portal code for custom methods (mobile money numbers etc.)
                    'transaction_no_1' => $request->input('payment_reference'), 'transaction_no_2' => $request->input('payment_reference'),
                    'transaction_no_3' => $request->input('payment_reference'), 'transaction_no_4' => $request->input('payment_reference'),
                    'transaction_no_5' => $request->input('payment_reference'), 'transaction_no_6' => $request->input('payment_reference'),
                    'transaction_no_7' => $request->input('payment_reference'),
                ]], $businessId, $user->id, false);
            }

            foreach ($products as $p) {
                if ($p['enable_stock']) {
                    $this->productUtil->decreaseProductQuantity($p['product_id'], $p['variation_id'], $location->id, $p['quantity']);
                }
            }
            $transaction->payment_status = $this->transactionUtil->updatePaymentStatus($transaction->id, $transaction->final_total);

            $this->transactionUtil->mapPurchaseSell([
                'id' => $businessId,
                'accounting_method' => $business->accounting_method,
                'location_id' => $location->id,
                'pos_settings' => $posSettings,
            ], $transaction->sell_lines()->get(), 'purchase');

            DB::commit();
        } catch (\App\Exceptions\PurchaseSellMismatch $e) {
            DB::rollBack();
            throw ValidationException::withMessages(['items' => $e->getMessage()]);
        } catch (\Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        try {
            $this->transactionUtil->activityLog($transaction, 'added', null, [], true, $businessId);
        } catch (\Throwable $e) {
            // the sale is saved; a missing log line is not worth failing for
        }

        $sale = Transaction::with(['contact', 'location', 'sales_person', 'sell_lines.variations.product', 'payment_lines'])->find($transaction->id);

        return response()->json([
            'success' => true,
            'message' => 'Sale '.$sale->invoice_no.' saved',
            'data' => $this->salePayload($sale, $paid, $change, $request->payment_method),
        ], 201);
    }

    // ---- helpers ----

    private function permittedLocations(Request $request)
    {
        $user = $request->user();
        $locations = BusinessLocation::whereIn('business_id', MobileAdmin::scope($request))->where('is_active', 1)
            ->orderBy('business_id')->orderBy('id')->get();
        $permitted = $user->permitted_locations($user->business_id);
        // app-role users usually have no portal branch permissions: they may sell from every branch.
        // Portal branch permissions only cover the user's own business.
        if ($permitted !== 'all' && ! empty($permitted)) {
            $locations = $locations->filter(fn ($l) => $l->business_id != $user->business_id || in_array($l->id, $permitted))->values();
        }

        return $locations;
    }

    private function location(Request $request, $id): BusinessLocation
    {
        $location = $this->permittedLocations($request)->firstWhere('id', (int) $id);
        if (! $location) {
            throw ValidationException::withMessages(['location_id' => 'You cannot sell from this branch.']);
        }

        return $location;
    }

    /** key => label. The branch's own list (portal: location payment settings), or all methods when it has none set. */
    private function paymentMethods(BusinessLocation $location): array
    {
        $methods = $this->transactionUtil->payment_types($location, false, $location->business_id);
        if (! $methods) {
            $methods = $this->transactionUtil->payment_types(null, false, $location->business_id);
        }
        // custom methods the business never named are not offered
        return array_filter($methods, fn ($label, $key) => ! str_starts_with($key, 'custom_pay_') || $label !== __('lang_v1.custom_payment', ['number' => substr($key, -1)]), ARRAY_FILTER_USE_BOTH);
    }

    private function walkInCustomer($businessId): ?Contact
    {
        return Contact::where('business_id', $businessId)->where('is_default', 1)->first();
    }

    /** Chosen customer, a customer found by phone, a new one (name + phone), or null for walk-in. */
    private function contact(Request $request, $businessId, $userId): ?Contact
    {
        if ($request->filled('contact_id')) {
            $contact = Contact::where('business_id', $businessId)->whereIn('type', ['customer', 'both'])->find($request->contact_id);
            if (! $contact) {
                throw ValidationException::withMessages(['contact_id' => 'Customer not found.']);
            }

            return $contact;
        }
        $phone = trim((string) $request->customer_phone);
        $name = trim((string) $request->customer_name);
        if ($phone === '') {
            return null;
        }
        $digits = substr(preg_replace('/\D+/', '', $phone), -9);
        $existing = Contact::where('business_id', $businessId)->whereIn('type', ['customer', 'both'])
            ->where('mobile', 'like', '%'.$digits)->first();
        if ($existing) {
            return $existing;
        }
        $output = $this->contactUtil->createNewContact([
            'business_id' => $businessId,
            'type' => 'customer',
            'name' => $name !== '' ? $name : $phone,
            'first_name' => $name !== '' ? $name : $phone,
            'mobile' => $phone,
            'created_by' => $userId,
            'contact_status' => 'active',
        ]);

        return $output['data'] ?? null;
    }

    private function salePayload(Transaction $t, ?float $tendered = null, ?float $change = null, ?string $method = null): array
    {
        $methods = $t->location ? $this->paymentMethods($t->location) : [];
        $paid = (float) $t->payment_lines->where('is_return', 0)->sum('amount');
        $firstMethod = $method ?? optional($t->payment_lines->first())->method;
        $location = $t->location;

        return [
            'id' => $t->id,
            'invoice_no' => $t->invoice_no,
            'date' => optional($t->transaction_date ? \Carbon\Carbon::parse($t->transaction_date) : null)->format('Y-m-d H:i'),
            'location' => $location ? [
                'id' => $location->id,
                'name' => $location->name,
                'address' => collect([$location->landmark, $location->city])->filter()->implode(', ') ?: null,
                'phone' => $location->mobile,
            ] : null,
            'customer' => $t->contact ? ['id' => $t->contact->id, 'name' => $t->contact->name, 'phone' => $t->contact->mobile, 'walk_in' => (bool) $t->contact->is_default] : null,
            'sold_by' => $t->sales_person ? trim($t->sales_person->first_name.' '.$t->sales_person->last_name) : null,
            'lines' => $t->sell_lines->map(fn ($l) => [
                'name' => optional(optional($l->variations)->product)->name
                    .(optional(optional($l->variations)->product)->type === 'variable' && optional($l->variations)->name !== 'DUMMY' ? ' - '.$l->variations->name : ''),
                'sku' => optional($l->variations)->sub_sku,
                'quantity' => (float) $l->quantity,
                'unit_price' => round((float) $l->unit_price_inc_tax, 2),
                'total' => round((float) $l->unit_price_inc_tax * (float) $l->quantity, 2),
            ])->values(),
            'subtotal' => round((float) $t->total_before_tax, 2),
            'discount' => round((float) $t->discount_amount, 2),
            'total' => round((float) $t->final_total, 2),
            'paid' => round($paid, 2),
            'tendered' => $tendered !== null ? round($tendered, 2) : round($paid, 2),
            'change' => $change !== null ? $change : 0,
            'balance' => round(max((float) $t->final_total - $paid, 0), 2),
            'payment_method' => $firstMethod,
            'payment_method_label' => $firstMethod ? ($methods[$firstMethod] ?? ucfirst(str_replace('_', ' ', $firstMethod))) : null,
            'payment_status' => $t->payment_status,
            'note' => $t->additional_notes,
        ];
    }
}
