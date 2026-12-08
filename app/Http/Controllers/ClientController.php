<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Client;
use App\Models\EcommerceClient;
use App\Models\PaymentMethod;
use App\Models\PaymentOpeningBalance;
use App\Models\PaymentSale;
use App\Models\PaymentSaleReturns;
use App\Models\Quotation;
use App\Models\Sale;
use App\Models\SaleReturn;
use App\Models\Setting;
use App\Services\CustomerCreditService;
use App\Support\CustomerPhoneNormalizer;
use App\utils\helpers;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use ArPHP\I18N\Arabic;
use PhpOffice\PhpSpreadsheet\IOFactory;

class ClientController extends BaseController
{
    // ------------- Get ALL Customers -------------\\

    public function index(request $request, CustomerCreditService $creditService)
    {
        $this->authorizeForUser($request->user('api'), 'view', Client::class);

        $perPage = $request->limit;
        $pageStart = max(1, (int) $request->get('page', 1));

        $allowedSorts = [
            'id', 'code', 'name', 'firstname', 'lastname', 'username',
            'company_name', 'phone', 'email', 'country', 'state', 'city',
            'zip', 'points', 'opening_balance', 'credit_limit', 'created_at',
        ];
        $order = in_array($request->SortField, $allowedSorts, true) ? $request->SortField : 'id';
        $dir = strtolower((string) ($request->SortType ?: 'desc'));
        if (! in_array($dir, ['asc', 'desc'], true)) {
            $dir = 'desc';
        }

        $escapeLike = static function (string $value): string {
            return addcslashes($value, '%_\\');
        };

        $filtered = Client::query()->whereNull('deleted_at');

        $hasSearchOrFilter = false;
        foreach (['name', 'code', 'phone', 'email'] as $col) {
            $filterVal = trim((string) $request->get($col, ''));
            if ($filterVal !== '') {
                $hasSearchOrFilter = true;
                if ($col === 'code' && ! preg_match('/^\d+$/', $filterVal)) {
                    $filtered->whereRaw('1 = 0');
                } else {
                    $filtered->where($col, 'LIKE', '%' . $escapeLike($filterVal) . '%');
                }
            }
        }

        $search = trim((string) $request->get('search', ''));
        if ($search !== '') {
            $hasSearchOrFilter = true;
            $escaped = $escapeLike($search);
            $like = '%' . $escaped . '%';
            $isDigitsOnly = (bool) preg_match('/^\d+$/', $search);

            $filtered->where(function ($query) use ($like, $isDigitsOnly, $search, $escapeLike) {
                $query->where('name', 'LIKE', $like)
                    ->orWhere('phone', 'LIKE', $like)
                    ->orWhere('email', 'LIKE', $like);

                if ($isDigitsOnly) {
                    $query->orWhere('code', 'LIKE', $like);
                    if (strpos($search, '0') !== 0 && strlen($search) >= 7) {
                        $query->orWhere('phone', 'LIKE', '%0' . $escapeLike($search) . '%');
                    }
                }
            });
        }

        $isUnpaginated = ($perPage == '-1' || empty($perPage) || (int) $perPage <= 0);
        $useCoveringPass = ! $isUnpaginated
            && $hasSearchOrFilter
            && in_array($order, ['id', 'code', 'phone', 'name', 'email'], true)
            && $this->hasClientsSearchCoverIndex();

        if ($useCoveringPass) {
            // Single covering-index scan returns exact total count + sorted page IDs with zero table bookmark lookups
            $perPageInt = max(1, (int) $perPage);
            $offSet = max(0, ($pageStart * $perPageInt) - $perPageInt);

            $matchingIds = (clone $filtered)
                ->from(DB::raw('`clients` USE INDEX (`clients_search_cover_idx`)'))
                ->orderBy($order, $dir)
                ->pluck('id')
                ->map(static fn ($id) => (int) $id)
                ->all();

            $totalRows = count($matchingIds);
            $pageIds = array_slice($matchingIds, $offSet, $perPageInt);

            if (empty($pageIds)) {
                $clients = collect();
            } else {
                $byId = Client::query()->whereIn('id', $pageIds)->get()->keyBy('id');
                $clients = collect($pageIds)
                    ->map(static fn (int $id) => $byId->get($id))
                    ->filter()
                    ->values();
            }
        } else {
            $totalRows = (clone $filtered)->count();

            if ($totalRows === 0) {
                $clients = collect();
            } elseif ($isUnpaginated) {
                $clients = $filtered->orderBy($order, $dir)->get();
            } else {
                $perPageInt = max(1, (int) $perPage);
                $offSet = max(0, ($pageStart * $perPageInt) - $perPageInt);

                $pageIds = (clone $filtered)
                    ->orderBy($order, $dir)
                    ->offset($offSet)
                    ->limit($perPageInt)
                    ->pluck('id')
                    ->map(static fn ($id) => (int) $id)
                    ->all();

                if (empty($pageIds)) {
                    $clients = collect();
                } else {
                    $byId = Client::query()->whereIn('id', $pageIds)->get()->keyBy('id');
                    $clients = collect($pageIds)
                        ->map(static fn (int $id) => $byId->get($id))
                        ->filter()
                        ->values();
                }
            }
        }

        $data = $this->buildClientRowsData($clients);

        if ($request->boolean('skip_meta')) {
            return response()->json([
                'clients' => $data,
                'totalRows' => $totalRows,
            ]);
        }

        $company_info = Setting::whereNull('deleted_at')->first();
        $accounts = Account::whereNull('deleted_at')->orderBy('id', 'desc')->get(['id', 'account_name']);

        $clientsWithoutEcommerce = DB::table('clients')
            ->whereNull('clients.deleted_at')
            ->leftJoin('ecommerce_clients', 'ecommerce_clients.client_id', '=', 'clients.id')
            ->whereNull('ecommerce_clients.client_id')
            ->count();

        $payment_methods = PaymentMethod::whereNull('deleted_at')->get(['id', 'name']);

        return response()->json([
            'clients' => $data,
            'company_info' => $company_info,
            'totalRows' => $totalRows,
            'clients_without_ecommerce' => $clientsWithoutEcommerce,
            'accounts' => $accounts,
            'payment_methods' => $payment_methods,
        ]);
    }

    /**
     * Batch-hydrate financial, ecommerce, and credit metrics for a collection of clients without N+1 queries.
     */
    private function buildClientRowsData($clients): array
    {
        if ($clients->isEmpty()) {
            return [];
        }

        $clientIds = $clients->pluck('id')->map(static fn ($id) => (int) $id)->unique()->values()->all();

        $ecommerceSet = array_fill_keys(
            DB::table('ecommerce_clients')
                ->whereNull('deleted_at')
                ->whereIn('client_id', $clientIds)
                ->pluck('client_id')
                ->map(static fn ($id) => (int) $id)
                ->all(),
            true
        );

        $salesTotalsByClient = [];
        foreach (
            DB::table('sales')
                ->whereNull('deleted_at')
                ->where('statut', 'completed')
                ->whereIn('client_id', $clientIds)
                ->groupBy('client_id')
                ->selectRaw('client_id, COALESCE(SUM(GrandTotal), 0) AS total_amount, COALESCE(SUM(paid_amount), 0) AS total_paid')
                ->get() as $row
        ) {
            $salesTotalsByClient[(int) $row->client_id] = [
                'total_amount' => (float) $row->total_amount,
                'total_paid' => (float) $row->total_paid,
            ];
        }

        $returnTotalsByClient = [];
        foreach (
            DB::table('sale_returns')
                ->whereNull('deleted_at')
                ->whereIn('client_id', $clientIds)
                ->groupBy('client_id')
                ->selectRaw('client_id, COALESCE(SUM(GrandTotal), 0) AS total_amount_return, COALESCE(SUM(paid_amount), 0) AS total_paid_return')
                ->get() as $row
        ) {
            $returnTotalsByClient[(int) $row->client_id] = [
                'total_amount_return' => (float) $row->total_amount_return,
                'total_paid_return' => (float) $row->total_paid_return,
            ];
        }

        // Batch credit usage calculation matching CustomerCreditService::availableCredit()
        $invoiceDueByClient = [];
        $unpaidSales = DB::table('sales')
            ->whereNull('deleted_at')
            ->where('statut', 'completed')
            ->whereIn('client_id', $clientIds)
            ->whereRaw('(COALESCE(GrandTotal, 0) - COALESCE(paid_amount, 0)) > 0.009')
            ->get(['id', 'client_id', 'GrandTotal', 'paid_amount']);

        if ($unpaidSales->isNotEmpty()) {
            $unpaidSaleIds = $unpaidSales->pluck('id')->map(static fn ($id) => (int) $id)->all();

            static $hasReturnStatut = null;
            static $hasSaleExchanges = null;
            if ($hasReturnStatut === null) {
                $hasReturnStatut = Schema::hasColumn('sale_returns', 'statut');
                $hasSaleExchanges = Schema::hasTable('sale_exchanges');
            }

            $linkedReturnDueBySale = [];
            $linkedReturnQuery = DB::table('sale_returns')
                ->whereNull('deleted_at')
                ->whereIn('sale_id', $unpaidSaleIds);
            if ($hasReturnStatut) {
                $linkedReturnQuery->whereNotIn('statut', ['cancelled', 'canceled', 'voided']);
            }
            foreach (
                $linkedReturnQuery
                    ->groupBy('sale_id')
                    ->selectRaw('sale_id, SUM(GREATEST(0, COALESCE(GrandTotal, 0) - COALESCE(paid_amount, 0))) AS return_due')
                    ->get() as $lr
            ) {
                $linkedReturnDueBySale[(int) $lr->sale_id] = (float) $lr->return_due;
            }

            $exchangeCreditBySale = [];
            if ($hasSaleExchanges) {
                $exchanges = DB::table('sale_exchanges')
                    ->join('sale_returns', 'sale_returns.id', '=', 'sale_exchanges.sale_return_id')
                    ->join('sales as original_sales', 'original_sales.id', '=', 'sale_exchanges.original_sale_id')
                    ->whereIn('sale_exchanges.replacement_sale_id', $unpaidSaleIds)
                    ->where('sale_exchanges.status', 'completed')
                    ->whereNull('sale_returns.deleted_at')
                    ->get([
                        'sale_exchanges.replacement_sale_id',
                        'sale_returns.GrandTotal',
                        'sale_returns.paid_amount',
                        'original_sales.paid_amount as original_paid_amount',
                    ]);
                foreach ($exchanges as $ex) {
                    $repId = (int) $ex->replacement_sale_id;
                    if (! isset($exchangeCreditBySale[$repId])) {
                        $exchangeCreditBySale[$repId] = min(
                            max(0.0, (float) $ex->GrandTotal - (float) $ex->paid_amount),
                            max(0.0, (float) $ex->original_paid_amount)
                        );
                    }
                }
            }

            foreach ($unpaidSales as $saleRow) {
                $sid = (int) $saleRow->id;
                $cid = (int) $saleRow->client_id;
                $base = max(0.0, round((float) $saleRow->GrandTotal - (float) $saleRow->paid_amount, 2));
                $outstanding = max(
                    0.0,
                    round($base - ($linkedReturnDueBySale[$sid] ?? 0.0) - ($exchangeCreditBySale[$sid] ?? 0.0), 2)
                );
                $invoiceDueByClient[$cid] = ($invoiceDueByClient[$cid] ?? 0.0) + $outstanding;
            }
        }

        static $hasShipmentItems = null;
        if ($hasShipmentItems === null) {
            $hasShipmentItems = Schema::hasTable('shipment_items');
        }

        $reservedCreditByClient = [];
        if ($hasShipmentItems) {
            $orderedShipments = DB::table('shipment_items')
                ->join('shipments', 'shipment_items.shipment_id', '=', 'shipments.id')
                ->join('sales', 'shipments.sale_id', '=', 'sales.id')
                ->whereNull('shipments.deleted_at')
                ->whereNull('sales.deleted_at')
                ->whereIn('sales.client_id', $clientIds)
                ->where('sales.statut', 'ordered')
                ->groupBy('sales.id', 'sales.client_id', 'sales.GrandTotal', 'sales.paid_amount')
                ->selectRaw('sales.client_id, sales.GrandTotal, sales.paid_amount, SUM(shipment_items.item_total) AS shipped_total')
                ->get();

            foreach ($orderedShipments as $os) {
                $cid = (int) $os->client_id;
                $saleDue = max(0.0, (float) $os->GrandTotal - (float) $os->paid_amount);
                $shippedUnpaid = max(0.0, (float) $os->shipped_total - (float) $os->paid_amount);
                $reservedCreditByClient[$cid] = ($reservedCreditByClient[$cid] ?? 0.0) + min($saleDue, $shippedUnpaid);
            }
        }

        $data = [];
        foreach ($clients as $client) {
            $cid = (int) $client->id;
            $salesTotals = $salesTotalsByClient[$cid] ?? ['total_amount' => 0.0, 'total_paid' => 0.0];
            $returnTotals = $returnTotalsByClient[$cid] ?? ['total_amount_return' => 0.0, 'total_paid_return' => 0.0];

            $totalAmount = $salesTotals['total_amount'];
            $totalPaid = $salesTotals['total_paid'];
            $due = $totalAmount - $totalPaid;

            $totalAmountReturn = $returnTotals['total_amount_return'];
            $totalPaidReturn = $returnTotals['total_paid_return'];
            $returnDue = $totalAmountReturn - $totalPaidReturn;

            $openingBalance = (float) ($client->opening_balance ?? 0);
            $creditLimit = max(0.0, round((float) ($client->credit_limit ?? 0), 2));
            $creditUsed = max(
                0.0,
                round($openingBalance + ($invoiceDueByClient[$cid] ?? 0.0) + round($reservedCreditByClient[$cid] ?? 0.0, 2), 2)
            );
            $availableCredit = (float) max(0.0, round($creditLimit - $creditUsed, 2));

            $data[] = [
                'client_ecommerce' => isset($ecommerceSet[$cid]) ? 'yes' : 'no',
                'total_amount' => $totalAmount,
                'total_paid' => $totalPaid,
                'due' => $due,
                'total_amount_return' => $totalAmountReturn,
                'total_paid_return' => $totalPaidReturn,
                'return_Due' => $returnDue,
                'id' => $client->id,
                'firstname' => $client->firstname,
                'lastname' => $client->lastname,
                'name' => $client->name,
                'username' => $client->username,
                'company_name' => $client->company_name,
                'phone' => $client->phone,
                'display_phone' => $client->display_phone,
                'tax_number' => $client->tax_number,
                'code' => $client->code,
                'email' => $client->email,
                'woocommerce_id' => $client->woocommerce_id,
                'country' => $client->country,
                'city' => $client->city,
                'state' => $client->state,
                'zip' => $client->zip,
                'adresse' => $client->adresse,
                'is_royalty_eligible' => $client->is_royalty_eligible,
                'points' => $client->points,
                'opening_balance' => $client->opening_balance ?? 0,
                'credit_limit' => $client->credit_limit ?? 0,
                'available_credit' => $availableCredit,
                'net_balance' => $openingBalance + $due - $returnDue,
            ];
        }

        return $data;
    }

    // ------------- Export ALL Customers With Every Detail -------------\\

    public function exportAll(Request $request)
    {
        $this->authorizeForUser($request->user('api'), 'view', Client::class);

        $escapeLike = static function (string $value): string {
            return addcslashes($value, '%_\\');
        };

        $allowedSorts = [
            'id', 'code', 'name', 'firstname', 'lastname', 'username',
            'company_name', 'phone', 'email', 'country', 'state', 'city',
            'zip', 'points', 'opening_balance', 'credit_limit', 'created_at',
        ];
        $sortField = in_array($request->get('SortField'), $allowedSorts, true)
            ? $request->get('SortField')
            : 'id';
        $sortDir = strtolower((string) $request->get('SortType', 'desc')) === 'asc' ? 'asc' : 'desc';

        $clientsQuery = DB::table('clients')->whereNull('deleted_at');

        foreach (['name', 'code', 'phone', 'email'] as $filterCol) {
            $val = trim((string) $request->get($filterCol, ''));
            if ($val !== '') {
                $clientsQuery->where($filterCol, 'LIKE', '%' . $escapeLike($val) . '%');
            }
        }

        $search = trim((string) $request->get('search', ''));
        if ($search !== '') {
            $like = '%' . $escapeLike($search) . '%';
            $clientsQuery->where(function ($q) use ($like) {
                $q->where('name', 'LIKE', $like)
                    ->orWhere('code', 'LIKE', $like)
                    ->orWhere('phone', 'LIKE', $like)
                    ->orWhere('email', 'LIKE', $like)
                    ->orWhere('company_name', 'LIKE', $like)
                    ->orWhere('city', 'LIKE', $like);
            });
        }

        // 1. Pre-aggregate sales metrics per client_id in one grouped query
        $salesByClient = [];
        if (Schema::hasTable('sales')) {
            $salesRows = DB::table('sales')
                ->whereNull('deleted_at')
                ->whereNotIn('statut', ['cancelled', 'canceled', 'voided'])
                ->groupBy('client_id')
                ->selectRaw("
                    client_id,
                    SUM(CASE WHEN statut = 'completed' THEN 1 ELSE 0 END) AS completed_count,
                    SUM(CASE WHEN statut = 'ordered' THEN 1 ELSE 0 END) AS ordered_count,
                    SUM(CASE WHEN statut = 'completed' THEN COALESCE(GrandTotal, 0) ELSE 0 END) AS total_amount,
                    SUM(CASE WHEN statut = 'completed' THEN COALESCE(paid_amount, 0) ELSE 0 END) AS total_paid,
                    MAX(date) AS last_sale_date
                ")
                ->cursor();

            foreach ($salesRows as $row) {
                $cid = (int) $row->client_id;
                $salesByClient[$cid] = [
                    (int) $row->completed_count,
                    (int) $row->ordered_count,
                    round((float) $row->total_amount, 2),
                    round((float) $row->total_paid, 2),
                    $row->last_sale_date ? (string) $row->last_sale_date : '',
                ];
            }
        }

        // 2. Pre-aggregate sale returns per client_id in one grouped query
        $returnsByClient = [];
        if (Schema::hasTable('sale_returns')) {
            $returnRows = DB::table('sale_returns')
                ->whereNull('deleted_at')
                ->groupBy('client_id')
                ->selectRaw('
                    client_id,
                    COUNT(*) AS return_count,
                    SUM(COALESCE(GrandTotal, 0)) AS total_return_amount,
                    SUM(COALESCE(paid_amount, 0)) AS total_return_paid
                ')
                ->cursor();

            foreach ($returnRows as $row) {
                $cid = (int) $row->client_id;
                $returnsByClient[$cid] = [
                    (int) $row->return_count,
                    round((float) $row->total_return_amount, 2),
                    round((float) $row->total_return_paid, 2),
                ];
            }
        }

        // 3. Pre-aggregate exact credit usage per client_id (matching CustomerCreditService)
        $invoiceDueByClient = [];
        if (Schema::hasTable('sales')) {
            $linkedReturnDueBySale = [];
            if (Schema::hasTable('sale_returns')) {
                $linkedReturnQuery = DB::table('sale_returns')
                    ->whereNull('deleted_at')
                    ->whereNotNull('sale_id');
                if (Schema::hasColumn('sale_returns', 'statut')) {
                    $linkedReturnQuery->whereNotIn('statut', ['cancelled', 'canceled', 'voided']);
                }
                $linkedReturns = $linkedReturnQuery
                    ->groupBy('sale_id')
                    ->selectRaw('sale_id, SUM(GREATEST(0, COALESCE(GrandTotal, 0) - COALESCE(paid_amount, 0))) AS return_due')
                    ->get();
                foreach ($linkedReturns as $lr) {
                    $linkedReturnDueBySale[(int) $lr->sale_id] = (float) $lr->return_due;
                }
            }

            $exchangeCreditBySale = [];
            if (Schema::hasTable('sale_exchanges') && Schema::hasTable('sale_returns')) {
                $exchanges = DB::table('sale_exchanges')
                    ->join('sale_returns', 'sale_returns.id', '=', 'sale_exchanges.sale_return_id')
                    ->join('sales as original_sales', 'original_sales.id', '=', 'sale_exchanges.original_sale_id')
                    ->where('sale_exchanges.status', 'completed')
                    ->whereNull('sale_returns.deleted_at')
                    ->get([
                        'sale_exchanges.replacement_sale_id',
                        'sale_returns.GrandTotal',
                        'sale_returns.paid_amount',
                        'original_sales.paid_amount as original_paid_amount',
                    ]);
                foreach ($exchanges as $ex) {
                    $repId = (int) $ex->replacement_sale_id;
                    if (!isset($exchangeCreditBySale[$repId])) {
                        $exchangeCreditBySale[$repId] = min(
                            max(0.0, (float) $ex->GrandTotal - (float) $ex->paid_amount),
                            max(0.0, (float) $ex->original_paid_amount)
                        );
                    }
                }
            }

            $unpaidSales = DB::table('sales')
                ->whereNull('deleted_at')
                ->where('statut', 'completed')
                ->whereRaw('(COALESCE(GrandTotal, 0) - COALESCE(paid_amount, 0)) > 0.009')
                ->select(['id', 'client_id', 'GrandTotal', 'paid_amount'])
                ->cursor();

            foreach ($unpaidSales as $saleRow) {
                $sid = (int) $saleRow->id;
                $cid = (int) $saleRow->client_id;
                $base = max(0.0, round((float) $saleRow->GrandTotal - (float) $saleRow->paid_amount, 2));
                $outstanding = max(
                    0.0,
                    round($base - ($linkedReturnDueBySale[$sid] ?? 0.0) - ($exchangeCreditBySale[$sid] ?? 0.0), 2)
                );
                if ($outstanding > 0) {
                    $invoiceDueByClient[$cid] = ($invoiceDueByClient[$cid] ?? 0.0) + $outstanding;
                }
            }
        }

        $reservedCreditByClient = [];
        if (Schema::hasTable('shipment_items') && Schema::hasTable('shipments') && Schema::hasTable('sales')) {
            $orderedShipments = DB::table('shipment_items')
                ->join('shipments', 'shipment_items.shipment_id', '=', 'shipments.id')
                ->join('sales', 'shipments.sale_id', '=', 'sales.id')
                ->whereNull('shipments.deleted_at')
                ->whereNull('sales.deleted_at')
                ->where('sales.statut', 'ordered')
                ->groupBy('sales.id', 'sales.client_id', 'sales.GrandTotal', 'sales.paid_amount')
                ->selectRaw('sales.client_id, sales.GrandTotal, sales.paid_amount, SUM(shipment_items.item_total) AS shipped_total')
                ->cursor();

            foreach ($orderedShipments as $os) {
                $cid = (int) $os->client_id;
                $saleDue = max(0.0, (float) $os->GrandTotal - (float) $os->paid_amount);
                $shippedUnpaid = max(0.0, (float) $os->shipped_total - (float) $os->paid_amount);
                $reserved = min($saleDue, $shippedUnpaid);
                if ($reserved > 0) {
                    $reservedCreditByClient[$cid] = ($reservedCreditByClient[$cid] ?? 0.0) + $reserved;
                }
            }
        }

        // 4. Preload ecommerce & portal account info
        $ecommerceByClient = [];
        if (Schema::hasTable('ecommerce_clients')) {
            foreach (DB::table('ecommerce_clients')->whereNull('deleted_at')->get(['client_id', 'email']) as $ec) {
                $ecommerceByClient[(int) $ec->client_id] = (string) ($ec->email ?? '');
            }
        }

        $portalByClient = [];
        if (Schema::hasTable('portal_clients')) {
            foreach (DB::table('portal_clients')->get(['client_id', 'email', 'status']) as $pc) {
                $portalByClient[(int) $pc->client_id] = [
                    'enabled' => ((int) $pc->status === 1),
                    'email' => (string) ($pc->email ?? ''),
                ];
            }
        }

        // 5. Preload any active customer custom fields & values
        $customFields = [];
        $customValuesByClient = [];
        if (Schema::hasTable('custom_fields') && Schema::hasTable('custom_field_values')) {
            $cfQuery = DB::table('custom_fields')
                ->where('entity_type', 'client')
                ->whereNull('deleted_at');
            if (Schema::hasColumn('custom_fields', 'is_active')) {
                $cfQuery->where('is_active', 1);
            }
            if (Schema::hasColumn('custom_fields', 'sort_order')) {
                $cfQuery->orderBy('sort_order');
            }
            $customFields = $cfQuery->orderBy('id')->get(['id', 'name', 'field_type'])->all();

            if (!empty($customFields)) {
                $cfIds = array_map(static fn ($f) => (int) $f->id, $customFields);
                $cfValues = DB::table('custom_field_values')
                    ->where('entity_type', Client::class)
                    ->whereIn('custom_field_id', $cfIds)
                    ->whereNull('deleted_at')
                    ->get(['entity_id', 'custom_field_id', 'value']);
                foreach ($cfValues as $cfv) {
                    $customValuesByClient[(int) $cfv->entity_id][(int) $cfv->custom_field_id] = $cfv->value;
                }
            }
        }

        $headings = [
            'Customer ID',
            'Code',
            'Full Name',
            'First Name',
            'Last Name',
            'Username',
            'Company Name',
            'Phone',
            'Email',
            'Tax Number',
            'Country',
            'State',
            'City',
            'Zip / Postal Code',
            'Address',
            'Loyalty Eligible',
            'Loyalty Points',
            'Credit Limit',
            'Credit Used',
            'Available Credit',
            'Opening Balance',
            'Completed Invoices',
            'Ordered Invoices',
            'Total Sale Amount',
            'Total Sale Paid',
            'Total Sale Due',
            'Return Count',
            'Total Sale Return Amount',
            'Total Sale Return Paid',
            'Total Sale Return Due',
            'Net Balance Due',
            'Last Sale Date',
            'Ecommerce Account',
            'Ecommerce Email',
            'Portal Access',
            'Portal Email',
            'WooCommerce ID',
            'QuickBooks ID',
            'Created At',
            'Updated At',
        ];

        foreach ($customFields as $cf) {
            $headings[] = (string) $cf->name;
        }

        $hasQuickbooksCol = Schema::hasColumn('clients', 'quickbooks_id');
        $selectCols = [
            'id', 'code', 'name', 'firstname', 'lastname', 'username', 'company_name',
            'phone', 'email', 'tax_number', 'country', 'state', 'city', 'zip', 'adresse',
            'is_royalty_eligible', 'points', 'credit_limit', 'opening_balance',
            'woocommerce_id', 'created_at', 'updated_at',
        ];
        if ($hasQuickbooksCol) {
            $selectCols[] = 'quickbooks_id';
        }

        $rows = [];
        foreach ($clientsQuery->select($selectCols)->orderBy($sortField, $sortDir)->cursor() as $client) {
            $cid = (int) $client->id;
            $sales = $salesByClient[$cid] ?? [0, 0, 0.0, 0.0, ''];
            $returns = $returnsByClient[$cid] ?? [0, 0.0, 0.0];

            $totalSaleAmount = $sales[2];
            $totalSalePaid = $sales[3];
            $saleDue = round($totalSaleAmount - $totalSalePaid, 2);

            $totalReturnAmount = $returns[1];
            $totalReturnPaid = $returns[2];
            $returnDue = round($totalReturnAmount - $totalReturnPaid, 2);

            $openingBalance = round((float) ($client->opening_balance ?? 0), 2);
            $netBalanceDue = round($openingBalance + $saleDue - $returnDue, 2);

            $creditLimit = max(0.0, round((float) ($client->credit_limit ?? 0), 2));
            $creditUsed = max(
                0.0,
                round($openingBalance + ($invoiceDueByClient[$cid] ?? 0.0) + ($reservedCreditByClient[$cid] ?? 0.0), 2)
            );
            $availableCredit = max(0.0, round($creditLimit - $creditUsed, 2));

            $hasEcommerce = array_key_exists($cid, $ecommerceByClient);
            $portal = $portalByClient[$cid] ?? null;

            $row = [
                $cid,
                $client->code !== null ? (string) $client->code : '',
                (string) ($client->name ?? ''),
                (string) ($client->firstname ?? ''),
                (string) ($client->lastname ?? ''),
                (string) ($client->username ?? ''),
                (string) ($client->company_name ?? ''),
                (string) ($client->phone ?? ''),
                (string) ($client->email ?? ''),
                (string) ($client->tax_number ?? ''),
                (string) ($client->country ?? ''),
                (string) ($client->state ?? ''),
                (string) ($client->city ?? ''),
                (string) ($client->zip ?? ''),
                (string) ($client->adresse ?? ''),
                ((int) ($client->is_royalty_eligible ?? 0) === 1) ? 'Yes' : 'No',
                round((float) ($client->points ?? 0), 2),
                $creditLimit,
                $creditUsed,
                $availableCredit,
                $openingBalance,
                $sales[0],
                $sales[1],
                $totalSaleAmount,
                $totalSalePaid,
                $saleDue,
                $returns[0],
                $totalReturnAmount,
                $totalReturnPaid,
                $returnDue,
                $netBalanceDue,
                $sales[4],
                $hasEcommerce ? 'Yes' : 'No',
                $hasEcommerce ? $ecommerceByClient[$cid] : '',
                ($portal && $portal['enabled']) ? 'Enabled' : 'Disabled',
                $portal ? $portal['email'] : '',
                $client->woocommerce_id !== null ? (string) $client->woocommerce_id : '',
                ($hasQuickbooksCol && $client->quickbooks_id !== null) ? (string) $client->quickbooks_id : '',
                $client->created_at ? (string) $client->created_at : '',
                $client->updated_at ? (string) $client->updated_at : '',
            ];

            if (!empty($customFields)) {
                foreach ($customFields as $cf) {
                    $rawVal = $customValuesByClient[$cid][(int) $cf->id] ?? null;
                    if ($rawVal === null || $rawVal === '') {
                        $row[] = '';
                    } elseif ($cf->field_type === 'checkbox') {
                        $row[] = ($rawVal === '1' || $rawVal === 1 || $rawVal === true) ? 'Yes' : 'No';
                    } else {
                        $row[] = (string) $rawVal;
                    }
                }
            }

            $rows[] = $row;
        }

        return response()->json([
            'headings' => $headings,
            'rows' => $rows,
            'total' => count($rows),
        ]);
    }

    // ------------- Store new Customer -------------\\

    public function store(Request $request)
    {
        $this->authorizeForUser($request->user('api'), 'create', Client::class);

        $this->validate($request, [
            'name' => ['required', 'string', 'max:255'],
            'firstname' => ['nullable', 'string', 'max:255'],
            'lastname' => ['nullable', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:255'],
            'company_name' => ['nullable', 'string', 'max:255'],
            'email' => [
                'nullable', 'email', 'max:255',
                // Ensure email is unique in clients table (exclude soft-deleted)
                Rule::unique('clients', 'email')->whereNull('deleted_at'),
                // Ensure email is unique in ecommerce_clients table (exclude soft-deleted)
                Rule::unique('ecommerce_clients', 'email')->whereNull('deleted_at'),
            ],
            'phone' => $this->customerPhoneRules(),
            'credit_limit' => ['nullable', 'numeric', 'min:0'],
        ], [
            'phone.required' => 'The phone number is required.',
            'phone.regex' => 'The phone number must contain exactly 11 digits.',
        ]);

        if ((float) $request->input('credit_limit', 0) > 0) {
            $this->authorizeForUser($request->user('api'), 'updateCreditLimit', Client::class);
        }

        if ($request['is_royalty_eligible'] == '1' || $request['is_royalty_eligible'] == 'true') {
            $is_royalty_eligible = 1;
        } else {
            $is_royalty_eligible = 0;
        }

        $client = Client::create([
            'firstname' => $request['firstname'],
            'lastname' => $request['lastname'],
            'name' => $request['name'],
            'username' => $request->input('username'),
            'company_name' => $request->input('company_name'),
            'code' => $this->getNumberOrder(),
            'adresse' => $request['adresse'],
            'phone' => CustomerPhoneNormalizer::normalize($request['phone']),
            'email' => $request['email'],
            'country' => $request['country'],
            'city' => $request['city'],
            'state' => $request['state'],
            'zip' => $request['zip'],
            'tax_number' => $request['tax_number'],
            'is_royalty_eligible' => $is_royalty_eligible,
            'opening_balance' => $request['opening_balance'] ?? 0,
            'credit_limit' => $request['credit_limit'] ?? 0,
        ]);

        return response()->json($client);
    }

    // ------------ function show -----------\\

    public function show($id)
    {
        $client = Client::where('deleted_at', '=', null)->findOrFail($id);
        
        $accounts = Account::where('deleted_at', '=', null)->orderBy('id', 'desc')->get(['id', 'account_name']);
        $payment_methods = PaymentMethod::whereNull('deleted_at')->get(['id', 'name']);
        
        return response()->json([
            'client' => $client,
            'accounts' => $accounts,
            'payment_methods' => $payment_methods,
        ]);
    }

    // ------------- Update Customer -------------\\

    public function update(Request $request, $id)
    {
        $this->authorizeForUser($request->user('api'), 'update', Client::class);

        $existingClient = Client::whereNull('deleted_at')->findOrFail($id);
        $previousCreditLimit = round((float) ($existingClient->credit_limit ?? 0), 2);
        $newCreditLimit = $request->has('credit_limit')
            ? round((float) $request->input('credit_limit'), 2)
            : $previousCreditLimit;
        if ($newCreditLimit !== $previousCreditLimit) {
            $this->authorizeForUser($request->user('api'), 'updateCreditLimit', Client::class);
        }

        // Get existing ecommerce_client id if it exists (for ignoring in validation)
        $existingEcommerceClient = EcommerceClient::where('client_id', $id)
            ->whereNull('deleted_at')
            ->first();
        $ecommerceClientId = $existingEcommerceClient ? $existingEcommerceClient->id : null;

        // Validate input for both Client and EcommerceClient
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:255'],
            'firstname' => ['nullable', 'string', 'max:255'],
            'lastname' => ['nullable', 'string', 'max:255'],
            'username' => ['nullable', 'string', 'max:255'],
            'company_name' => ['nullable', 'string', 'max:255'],
            'adresse' => ['nullable', 'string', 'max:255'],
            'phone' => $this->customerPhoneRules((int) $id),
            'email' => [
                'nullable', 'email', 'max:255',
                // Ensure email is unique in clients table (ignore current client, exclude soft-deleted)
                Rule::unique('clients', 'email')
                    ->ignore($id)
                    ->whereNull('deleted_at'),
                // Ensure email is unique in ecommerce_clients table (ignore current ecommerce_client if exists, exclude soft-deleted)
                Rule::unique('ecommerce_clients', 'email')
                    ->ignore($ecommerceClientId)
                    ->whereNull('deleted_at'),
            ],
            'country' => ['nullable', 'string', 'max:100'],
            'city' => ['nullable', 'string', 'max:100'],
            'state' => ['nullable', 'string', 'max:100'],
            'zip' => ['nullable', 'string', 'max:20'],
            'tax_number' => ['nullable', 'string', 'max:100'],
            'credit_limit' => ['nullable', 'numeric', 'min:0'],

            // EcommerceClient-specific (optional)
            'status' => ['nullable', Rule::in(['active', 'inactive'])],
            'password' => ['nullable', 'string', 'min:6'],

            // flags
            'is_royalty_eligible' => ['nullable'],
        ], [
            'phone.required' => 'The phone number is required.',
            'phone.regex' => 'The phone number must contain exactly 11 digits.',
        ]);

        // Normalize boolean flag from various inputs: '1', 'true', true, etc.
        $isRoyaltyEligible = filter_var($request->input('is_royalty_eligible'), FILTER_VALIDATE_BOOLEAN) ? 1 : 0;

        DB::transaction(function () use ($request, $id, $isRoyaltyEligible, $existingEcommerceClient, $newCreditLimit) {
            // 1) Update Client
            // opening_balance is adjusted via the dedicated adjust-opening-balance endpoint
            Client::whereKey($id)->update([
                'firstname' => $request->input('firstname'),
                'lastname' => $request->input('lastname'),
                'name' => $request->input('name'),
                'username' => $request->input('username'),
                'company_name' => $request->input('company_name'),
                'adresse' => $request->input('adresse'),
                'phone' => CustomerPhoneNormalizer::normalize($request->input('phone')),
                'email' => $request->input('email'),
                'country' => $request->input('country'),
                'city' => $request->input('city'),
                'state' => $request->input('state'),
                'zip' => $request->input('zip'),
                'tax_number' => $request->input('tax_number'),
                'is_royalty_eligible' => $isRoyaltyEligible,
                'credit_limit' => $newCreditLimit,
            ]);

            // Portal credentials are managed separately. If this customer
            // already has a portal account, only sync non-empty values so
            // optional customer fields cannot invalidate portal login data.
            if ($existingEcommerceClient) {
                $portalPayload = [];

                if ($request->filled('username')) {
                    $portalPayload['username'] = $request->input('username');
                }

                if ($request->filled('email')) {
                    $portalPayload['email'] = $request->input('email');
                }

                if ($request->filled('password')) {
                    $portalPayload['password'] = Hash::make($request->input('password'));
                }

                if ($portalPayload) {
                    $existingEcommerceClient->update($portalPayload);
                }
            }
        });

        return response()->json(['success' => true]);
    }

    // ------------- delete client -------------\\

    public function destroy(Request $request, $id)
    {
        $this->authorizeForUser($request->user('api'), 'delete', Client::class);

        DB::transaction(function () use ($id) {
            $now = Carbon::now();

            // Soft delete Client
            Client::whereKey($id)->update(['deleted_at' => $now]);

            // Soft delete linked EcommerceClient (and optionally inactivate)
            EcommerceClient::where('client_id', $id)
                ->whereNull('deleted_at')
                ->update([
                    'deleted_at' => $now,
                    'status' => 0,
                ]);
        });

        return response()->json(['success' => true]);
    }

    // -------------- Delete by selection  ---------------\\

    public function delete_by_selection(Request $request)
    {
        $this->authorizeForUser($request->user('api'), 'delete', Client::class);

        $data = $request->validate([
            'selectedIds' => ['required', 'array', 'min:1'],
            'selectedIds.*' => ['integer'],
        ]);

        $ids = $data['selectedIds'];
        $now = Carbon::now();

        DB::transaction(function () use ($ids, $now) {
            // Soft delete all selected Clients
            Client::whereIn('id', $ids)->update(['deleted_at' => $now]);

            // Soft delete all linked EcommerceClient rows
            EcommerceClient::whereIn('client_id', $ids)
                ->whereNull('deleted_at')
                ->update([
                    'deleted_at' => $now,
                    'status' => 0,
                ]);
        });

        return response()->json(['success' => true]);
    }

    // ------------- get Number Order Customer -------------\\

    public function getNumberOrder()
    {
        $last = DB::table('clients')->latest('id')->first();

        if ($last) {
            $code = $last->code + 1;
        } else {
            $code = 1;
        }

        return $code;
    }

    public function getOpeningBalancePaymentNumberOrder()
    {
        $last = DB::table('client_opening_balance_payments')->latest('id')->first();

        if ($last) {
            $item = $last->Ref;
            $nwMsg = explode('_', $item);
            // Get the last part (the number) and all parts before it (the prefix)
            $lastPart = end($nwMsg); // Get the number part
            $prefix = implode('_', array_slice($nwMsg, 0, -1)); // Get everything before the number
            $inMsg = (int) $lastPart + 1;
            $code = $prefix . '_' . $inMsg;
        } else {
            $code = 'OB_PAY_1111';
        }

        return $code;
    }

    // ------------- Get Clients Without Paginate -------------\\

    public function Get_Clients_Without_Paginate()
    {
        $clients = Client::where('deleted_at', '=', null)->get(['id', 'name', 'phone']);
        $clients = $this->uniqueClientsByPhone($clients)->map(function ($c) {
            $phone = (string) ($c->phone ?? '');
            $display = $c->display_phone;
            return ['id' => $c->id, 'name' => $c->name, 'phone' => $phone, 'display_phone' => $display];
        });

        return response()->json($clients);
    }

    private function hasClientsSearchCoverIndex(): bool
    {
        static $hasCoverIdx = null;
        if ($hasCoverIdx !== null) {
            return $hasCoverIdx;
        }
        if (DB::getDriverName() !== 'mysql') {
            return $hasCoverIdx = false;
        }
        try {
            $rows = DB::select("SHOW INDEX FROM `clients` WHERE Key_name = 'clients_search_cover_idx'");
            $hasCoverIdx = ! empty($rows);
        } catch (\Throwable $e) {
            $hasCoverIdx = false;
        }

        return $hasCoverIdx;
    }

    public function search(Request $request)
    {
        if (! $request->user('api')->can('create', \App\Models\Sale::class)) {
            $this->authorizeForUser($request->user('api'), 'Sales_pos', \App\Models\Sale::class);
        }

        $search = trim((string) $request->input('q', ''));
        $limit = min(max((int) $request->input('limit', 20), 1), 50);
        $digits = preg_replace('/\D+/', '', $search) ?? '';
        $escapedSearch = addcslashes($search, '%_\\');

        $clientsQuery = Client::query()->whereNull('deleted_at');
        if ($search !== '' && $this->hasClientsSearchCoverIndex()) {
            $clientsQuery->from(DB::raw('`clients` USE INDEX (`clients_search_cover_idx`)'));
        }

        if ($search !== '') {
            $clientsQuery->where(function ($q) use ($escapedSearch, $digits) {
                $q->where('name', 'LIKE', "%{$escapedSearch}%")
                    ->orWhere('phone', 'LIKE', "%{$escapedSearch}%");

                if ($digits !== '') {
                    $noLeading = ltrim($digits, '0');
                    $q->orWhere('phone', 'LIKE', "%{$digits}%");
                    if ($noLeading !== '' && $noLeading !== $digits) {
                        $q->orWhere('phone', 'LIKE', "%{$noLeading}%");
                    }
                    if (strpos($digits, '0') !== 0) {
                        $q->orWhere('phone', 'LIKE', "%0{$digits}%");
                    }
                }
            });
        }

        $clients = $clientsQuery->orderBy('name')->limit($limit * 3)->get(['id', 'name', 'phone']);

        $payload = $this->uniqueClientsByPhone($clients)->map(function ($c) {
            $display = $c->display_phone;
            return ['id' => $c->id, 'name' => $c->name, 'phone' => $c->phone, 'display_phone' => $display];
        })->take($limit)->values();

        return response()->json(['clients' => $payload]);
    }

    private function uniqueClientsByPhone($clients)
    {
        return collect($clients)->unique(function ($client) {
            $phone = preg_replace('/\D+/', '', (string) ($client->phone ?? ''));

            return $phone !== '' ? 'phone:'.$phone : 'id:'.$client->id;
        })->values();
    }

    // ------------- Get Clients get_client_store_data Paginate -------------\\

    public function get_client_store_data($id)
    {
        $client = EcommerceClient::where('client_id', $id)->first();

        $data['id'] = $client->id;
        $data['client_id'] = $client->client_id;
        $item['name'] = $client->username;
        $data['email'] = $client->email;
        $data['NewPassword'] = null;

        return response()->json($data);
    }

    public function import(Request $request)
    {
        $this->authorizeForUser($request->user('api'), 'customers_import', Client::class);

        // 1) File validation that returns errors[] as array of strings
        $v = Validator::make($request->all(), [
            'customers' => 'required|file|mimes:xls,xlsx|max:20480', // 20MB
        ]);
        if ($v->fails()) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed',
                'errors' => $v->errors()->all(),  // <-- array of strings
            ], 422);
        }

        try {
            $sheet = $this->readImportSheet($request->file('customers')->getRealPath());
        } catch (\Throwable $e) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed',
                'errors' => ['Unable to read the Excel file. Please save it as a real .xlsx file and try again.'],
            ], 422);
        }
        if (empty($sheet)) {
            return response()->json([
                'status' => false,
                'message' => 'The imported file is empty.',
                'errors' => ['No data found in the uploaded file.'],
            ], 422);
        }

        // Normalize rows (with/without headers)
        $first = $sheet[0] ?? [];
        $assocInput = is_array($first) && count(array_filter(array_keys($first), 'is_string')) > 0;

        $normalized = [];
        if ($assocInput) {
            foreach ($sheet as $r) {
                $normalized[] = $this->normalizeAssocRow($r);
            }
        } else {
            $header = array_map(function ($h) {
                return $this->normalizeKey((string) $h);
            }, $first);
            for ($i = 1; $i < count($sheet); $i++) {
                $row = $sheet[$i];
                $assoc = [];
                foreach ($header as $idx => $key) {
                    $assoc[$key] = $row[$idx] ?? null;
                }
                $normalized[] = $this->normalizeAssocRow($assoc);
            }
        }

        $errors = [];
        $warnings = [];
        $prepared = [];
        $codesInFile = [];
        $emailsInFile = [];
        $phonesInFile = [];
        $lineBase = 2; // data start line if first row is header
        $nextCode = ((int) DB::table('clients')->max('code')) + 1;
        $explicitCodesInFile = [];
        $existingPhones = [];

        Client::whereNull('deleted_at')
            ->whereNotNull('phone')
            ->pluck('phone')
            ->each(function ($phone) use (&$existingPhones) {
                $phoneKey = $this->normalizePhoneForImport((string) $phone);
                if ($phoneKey !== '') {
                    $existingPhones[$phoneKey] = (string) $phone;
                }
            });

        foreach ($normalized as $row) {
            $codeRaw = $row['code'] ?? null;
            if ($codeRaw !== null && $codeRaw !== '' && is_numeric($codeRaw) && intval($codeRaw) == $codeRaw) {
                $explicitCodesInFile[intval($codeRaw)] = true;
            }
        }

        foreach ($normalized as $i => $row) {
            $line = $i + $lineBase;
            $skipRow = false;
            $name = isset($row['name']) ? trim((string) $row['name']) : '';
            $firstname = isset($row['firstname']) ? trim((string) $row['firstname']) : '';
            $lastname = isset($row['lastname']) ? trim((string) $row['lastname']) : '';
            $codeRaw = $row['code'] ?? null;
            $email = isset($row['email']) ? trim((string) $row['email']) : '';
            $phone = isset($row['phone']) ? trim((string) $row['phone']) : '';
            $country = isset($row['country']) ? trim((string) $row['country']) : '';
            $city = isset($row['city']) ? trim((string) $row['city']) : '';
            $state = isset($row['state']) ? trim((string) $row['state']) : '';
            $zip = isset($row['zip']) ? trim((string) $row['zip']) : '';
            $adresse = isset($row['adresse']) ? trim((string) $row['adresse']) : '';
            $tax_number = isset($row['tax_number']) ? trim((string) $row['tax_number']) : '';
            $opening_balance_raw = $row['opening_balance'] ?? null;

            if ($name === '') {
                $warnings[] = "Row {$line} skipped: full name is required.";
                $skipRow = true;
            }

            if ($phone === '') {
                $warnings[] = "Row {$line} skipped: phone is required.";
                $skipRow = true;
            } else {
                $phoneKey = $this->normalizePhoneForImport($phone);
                if ($phoneKey === '') {
                    $warnings[] = "Row {$line} skipped: phone '{$phone}' is not valid.";
                    $skipRow = true;
                } elseif (! preg_match('/^3\d{9}$/', $phoneKey)) {
                    $warnings[] = "Row {$line} skipped: phone '{$phone}' must be a 10 digit number starting with 3.";
                    $skipRow = true;
                } elseif (isset($phonesInFile[$phoneKey])) {
                    $warnings[] = "Row {$line} skipped: duplicate phone '{$phone}' found in the file (also on row {$phonesInFile[$phoneKey]}).";
                    $skipRow = true;
                } elseif (isset($existingPhones[$phoneKey])) {
                    $warnings[] = "Row {$line} skipped: phone '{$phone}' already exists for another customer.";
                    $skipRow = true;
                } else {
                    $phonesInFile[$phoneKey] = $line;
                }
            }

            if ($skipRow) {
                continue;
            }

            $code = null;
            if ($codeRaw === null || $codeRaw === '') {
                while (isset($codesInFile[$nextCode]) || isset($explicitCodesInFile[$nextCode])) {
                    $nextCode++;
                }
                $code = $nextCode++;
            } elseif (is_numeric($codeRaw) && intval($codeRaw) == $codeRaw) {
                $code = intval($codeRaw);
            } else {
                $errors[] = "Row {$line}: code '{$codeRaw}' is not a valid integer.";
            }

            if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = "Row {$line}: email '{$email}' is not valid.";
            }

            if ($code !== null) {
                if (isset($codesInFile[$code])) {
                    $errors[] = "Row {$line}: duplicate code '{$code}' found in the file (also on row {$codesInFile[$code]}).";
                } else {
                    $codesInFile[$code] = $line;
                }
            }

            // Check for duplicate emails within the file
            if ($email !== '') {
                if (isset($emailsInFile[$email])) {
                    $errors[] = "Row {$line}: duplicate email '{$email}' found in the file (also on row {$emailsInFile[$email]}).";
                } else {
                    $emailsInFile[$email] = $line;
                }
            }

            // opening_balance: optional numeric; default 0 when empty
            $opening_balance = 0.0;
            if ($opening_balance_raw !== null && $opening_balance_raw !== '') {
                if (is_numeric($opening_balance_raw)) {
                    $opening_balance = (float) $opening_balance_raw;
                } else {
                    $errors[] = "Row {$line}: opening_balance '{$opening_balance_raw}' is not a valid number.";
                }
            }

            $prepared[] = [
                'name' => $name,
                'firstname' => $firstname ?: null,
                'lastname' => $lastname ?: null,
                'code' => $code,
                'email' => $email ?: null,
                'phone' => CustomerPhoneNormalizer::normalize($phone) ?: null,
                'country' => $country ?: null,
                'city' => $city ?: null,
                'state' => $state ?: null,
                'zip' => $zip ?: null,
                'adresse' => $adresse ?: null,
                'tax_number' => $tax_number ?: null,
                'opening_balance' => $opening_balance,
            ];
        }

        // DB duplicates - codes
        $codes = array_values(array_filter(array_map(function ($r) {
            return $r['code'];
        }, $prepared), function ($v) {
            return $v !== null;
        }));
        if (! empty($codes)) {
            $dupes = Client::whereNull('deleted_at')->whereIn('code', $codes)->pluck('code')->all();
            foreach ($dupes as $dup) {
                $errors[] = "code '{$dup}' already exists in the system.";
            }
        }

        // DB duplicates - emails (check both clients and ecommerce_clients tables)
        $emails = array_values(array_filter(array_map(function ($r) {
            return $r['email'];
        }, $prepared), function ($v) {
            return $v !== null && $v !== '';
        }));
        if (! empty($emails)) {
            // Check for duplicate emails in clients table
            $dupesInClients = Client::whereNull('deleted_at')
                ->whereIn('email', $emails)
                ->pluck('email')
                ->all();
            foreach ($dupesInClients as $dupEmail) {
                $errors[] = "email '{$dupEmail}' already exists in clients table.";
            }

            // Check for duplicate emails in ecommerce_clients table
            $dupesInEcommerce = EcommerceClient::whereNull('deleted_at')
                ->whereIn('email', $emails)
                ->pluck('email')
                ->all();
            foreach ($dupesInEcommerce as $dupEmail) {
                $errors[] = "email '{$dupEmail}' already exists in ecommerce_clients table.";
            }
        }

        if (! empty($errors)) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed',
                'errors' => $errors,   // <-- array of strings (UI now uses ONLY this)
            ], 422);
        }

        if (empty($prepared)) {
            return response()->json([
                'status' => false,
                'message' => 'Validation failed',
                'errors' => ['No valid customer rows found. Phone must be a unique 10 digit number starting with 3.'],
            ], 422);
        }

        // Insert
        $now = now();
        $insertRows = [];
        foreach ($prepared as $r) {
            $insertRows[] = [
                'name' => $r['name'],
                'firstname' => $r['firstname'] ?? null,
                'lastname' => $r['lastname'] ?? null,
                'code' => $r['code'],
                'email' => $r['email'],
                'phone' => $r['phone'],
                'country' => $r['country'],
                'city' => $r['city'],
                'state' => $r['state'] ?? null,
                'zip' => $r['zip'] ?? null,
                'adresse' => $r['adresse'],
                'tax_number' => $r['tax_number'],
                'opening_balance' => $r['opening_balance'] ?? 0,
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::transaction(function () use ($insertRows) {
            foreach (array_chunk($insertRows, 1000) as $chunk) {
                Client::insert($chunk);
            }
        });

        return response()->json([
            'status' => true,
            'imported' => count($insertRows),
            'warnings' => $warnings,
        ]);
    }

    private function readImportSheet(string $path): array
    {
        $readerType = IOFactory::identify($path);
        $reader = IOFactory::createReader($readerType);

        if (method_exists($reader, 'setReadDataOnly')) {
            $reader->setReadDataOnly(true);
        }

        $spreadsheet = $reader->load($path);
        $sheet = $spreadsheet->getActiveSheet()->toArray(null, true, true, false);
        $spreadsheet->disconnectWorksheets();
        unset($spreadsheet);

        return array_values(array_filter($sheet, function ($row) {
            if (! is_array($row)) {
                return false;
            }

            foreach ($row as $value) {
                if ($value !== null && trim((string) $value) !== '') {
                    return true;
                }
            }

            return false;
        }));
    }

    private function normalizeAssocRow(array $row): array
    {
        $out = [];
        foreach ($row as $k => $v) {
            $key = $this->normalizeKey((string) $k);
            $out[$this->resolveSynonym($key)] = $v;
        }

        return $out;
    }

    private function normalizeKey(string $key): string
    {
        $key = trim(mb_strtolower($key));

        return preg_replace('/[.\\s\\-]+/u', '_', $key);
    }

    private function resolveSynonym(string $key): string
    {
        $map = [
            'fullname' => 'name', 'full_name' => 'name', 'client' => 'name', 'customer' => 'name', 'username' => 'name',
            'first_name' => 'firstname', 'firstname' => 'firstname',
            'last_name' => 'lastname', 'lastname' => 'lastname',
            'customer_code' => 'code', 'client_code' => 'code',
            'address' => 'adresse', 'addr' => 'adresse', 'tax' => 'tax_number', 'taxnumber' => 'tax_number',
            'tax_no' => 'tax_number', 'vat' => 'tax_number',
            'state_province' => 'state', 'province' => 'state', 'region' => 'state',
            'postal_code' => 'zip', 'postcode' => 'zip', 'zipcode' => 'zip',
            // opening balance synonyms
            'openingbalance' => 'opening_balance',
            'opening_bal' => 'opening_balance',
            'opening_balances' => 'opening_balance',
            'previous_due' => 'opening_balance',
            'previous_dues' => 'opening_balance',
        ];

        return isset($map[$key]) ? $map[$key] : $key;
    }

    private function normalizePhoneForImport(string $phone): string
    {
        $digits = preg_replace('/\D+/', '', $phone) ?? '';

        if (strlen($digits) === 11 && strpos($digits, '03') === 0) {
            return substr($digits, 1);
        }

        if (strlen($digits) === 12 && strpos($digits, '923') === 0) {
            return substr($digits, 2);
        }

        return $digits;
    }

    private function customerPhoneUniquenessKey(?string $phone): string
    {
        return CustomerPhoneNormalizer::identityKey($phone)
            ?? (preg_replace('/\D+/', '', (string) $phone) ?? '');
    }

    private function customerPhoneRules(?int $ignoreClientId = null): array
    {
        return [
            'bail',
            'required',
            'string',
            'regex:/^\d{11}$/',
            function (string $attribute, mixed $value, \Closure $fail) use ($ignoreClientId) {
                $phoneKey = $this->customerPhoneUniquenessKey((string) $value);
                $duplicate = Client::whereNull('deleted_at')
                    ->when($ignoreClientId, fn ($query) => $query->where('id', '<>', $ignoreClientId))
                    ->select(['id', 'phone'])
                    ->cursor()
                    ->contains(fn ($client) => $this->customerPhoneUniquenessKey($client->phone) === $phoneKey);

                if ($duplicate) {
                    $fail('This phone number is already registered for another customer.');
                }
            },
        ];
    }

    // ------------- clients_pay_due -------------\\

    public function clients_pay_due(Request $request)
    {
        $this->authorizeForUser($request->user('api'), 'pay_due', Client::class);

        if ($request['amount'] > 0) {
            $client = Client::findOrFail($request->client_id);
            $paid_amount_total = $request->amount;

            // STEP 1: Pay Opening Balance First (if exists)
            $opening_balance_paid = 0;
            if ($client->opening_balance > 0 && $paid_amount_total > 0) {
                if ($paid_amount_total >= $client->opening_balance) {
                    // Payment covers full opening balance
                    $opening_balance_paid = $client->opening_balance;
                    $paid_amount_total -= $client->opening_balance;
                    $client->opening_balance = 0;
                } else {
                    // Payment partially covers opening balance
                    $opening_balance_paid = $paid_amount_total;
                    $client->opening_balance -= $paid_amount_total;
                    $paid_amount_total = 0; // No money left for sales
                }
                $client->save();

                // Record opening balance payment in history table
                $payment_opening_balance = new PaymentOpeningBalance;
                $payment_opening_balance->client_id = $request->client_id;
                $payment_opening_balance->account_id = $request['account_id'] ? $request['account_id'] : null;
                $payment_opening_balance->Ref = $this->getOpeningBalancePaymentNumberOrder();
                $payment_opening_balance->date = Carbon::now();
                $payment_opening_balance->payment_method_id = $request['payment_method_id'];
                $payment_opening_balance->montant = $opening_balance_paid;
                $payment_opening_balance->change = 0;
                $payment_opening_balance->notes = $request['notes'];
                $payment_opening_balance->user_id = Auth::user()->id;
                $payment_opening_balance->save();

                // Update account balance if account is provided
                $account = Account::where('id', $request['account_id'])->exists();
                if ($account) {
                    $account = Account::find($request['account_id']);
                    $account->update([
                        'balance' => $account->balance + $opening_balance_paid,
                    ]);
                }
            }

            // STEP 2: Pay Current Sales (existing logic)
            if ($paid_amount_total > 0) {
                $client_sales_due = Sale::where('deleted_at', '=', null)
                    ->where('statut', 'completed')
                    ->where([
                        ['payment_statut', '!=', 'paid'],
                        ['client_id', $request->client_id],
                    ])->orderBy('date', 'asc')->get(); // Oldest first

                foreach ($client_sales_due as $key => $client_sale) {
                    if ($paid_amount_total == 0) {
                        break;
                    }
                    $due = $client_sale->GrandTotal - $client_sale->paid_amount;

                    if ($paid_amount_total >= $due) {
                        $amount = $due;
                        $payment_status = 'paid';
                    } else {
                        $amount = $paid_amount_total;
                        $payment_status = 'partial';
                    }

                    $payment_sale = new PaymentSale;
                    $payment_sale->sale_id = $client_sale->id;
                    $payment_sale->account_id = $request['account_id'] ? $request['account_id'] : null;
                    $payment_sale->Ref = app('App\Http\Controllers\PaymentSalesController')->getNumberOrder();
                    $payment_sale->date = Carbon::now();
                    $payment_sale->payment_method_id = $request['payment_method_id'];
                    $payment_sale->montant = $amount;
                    $payment_sale->change = 0;
                    $payment_sale->notes = $request['notes'];
                    $payment_sale->user_id = Auth::user()->id;
                    $payment_sale->save();

                    $account = Account::where('id', $request['account_id'])->exists();

                    if ($account) {
                        // Account exists, perform the update
                        $account = Account::find($request['account_id']);
                        $account->update([
                            'balance' => $account->balance + $amount,
                        ]);
                    }

                    $client_sale->paid_amount += $amount;
                    $client_sale->payment_statut = $payment_status;
                    $client_sale->save();

                    $paid_amount_total -= $amount;
                }
            }
        }

        return response()->json(['success' => true]);

    }

    // ------------- clients_pay_sale_return_due -------------\\

    public function pay_sale_return_due(Request $request)
    {
        $this->authorizeForUser($request->user('api'), 'pay_sale_return_due', Client::class);

        if ($request['amount'] > 0) {
            $client_sell_return_due = SaleReturn::where('deleted_at', '=', null)
                ->where([
                    ['payment_statut', '!=', 'paid'],
                    ['client_id', $request->client_id],
                ])->get();

            $paid_amount_total = $request->amount;

            foreach ($client_sell_return_due as $key => $client_sale_return) {
                if ($paid_amount_total == 0) {
                    break;
                }
                $due = $client_sale_return->GrandTotal - $client_sale_return->paid_amount;

                if ($paid_amount_total >= $due) {
                    $amount = $due;
                    $payment_status = 'paid';
                } else {
                    $amount = $paid_amount_total;
                    $payment_status = 'partial';
                }

                $payment_sale_return = new PaymentSaleReturns;
                $payment_sale_return->sale_return_id = $client_sale_return->id;
                $payment_sale_return->account_id = $request['account_id'] ? $request['account_id'] : null;
                $payment_sale_return->Ref = app('App\Http\Controllers\PaymentSaleReturnsController')->getNumberOrder();
                $payment_sale_return->date = Carbon::now();
                $payment_sale_return->payment_method_id = $request['payment_method_id'];
                $payment_sale_return->montant = $amount;
                $payment_sale_return->change = 0;
                $payment_sale_return->notes = $request['notes'];
                $payment_sale_return->user_id = Auth::user()->id;
                $payment_sale_return->save();

                $account = Account::where('id', $request['account_id'])->exists();

                if ($account) {
                    // Account exists, perform the update
                    $account = Account::find($request['account_id']);
                    $account->update([
                        'balance' => $account->balance - $amount,
                    ]);
                }

                $client_sale_return->paid_amount += $amount;
                $client_sale_return->payment_statut = $payment_status;
                $client_sale_return->save();

                $paid_amount_total -= $amount;
            }
        }

        return response()->json(['success' => true]);

    }

    public function getPoints(Request $request, $id)
    {
        $client = Client::find($id);

        if (! $client) {
            return response()->json([
                'success' => false,
                'message' => 'Client not found',
            ], 404);
        }

        return response()->json([
            'success' => true,
            'points' => $client->points,
            'is_royalty_eligible' => $client->is_royalty_eligible,
            'name' => $client->name,
        ]);
    }

    public function updatePoints(Request $request, $id)
    {
        $this->authorizeForUser($request->user('api'), 'view', Client::class);

        $request->validate([
            'points' => 'required',
        ]);

        $client = Client::findOrFail($id);
        $client->points = $request->points;
        $client->save();

        return response()->json(['success' => true]);
    }

    /**
     * Set an initial customer credit limit from the shipment workflow.
     * This endpoint intentionally cannot replace an existing non-zero limit.
     */
    public function setInitialCreditLimit(Request $request, $id)
    {
        $this->authorizeForUser($request->user('api'), 'updateCreditLimit', Client::class);

        $validated = $request->validate([
            'credit_limit' => ['required', 'numeric', 'gt:0', 'max:9999999999999.99'],
        ]);

        $result = DB::transaction(function () use ($id, $validated) {
            $client = Client::whereNull('deleted_at')->whereKey($id)->lockForUpdate()->firstOrFail();
            $previous = round((float) ($client->credit_limit ?? 0), 2);

            if ($previous > 0) {
                throw ValidationException::withMessages([
                    'credit_limit' => ['This customer already has a credit limit. Edit the customer to change it.'],
                ]);
            }

            $client->credit_limit = round((float) $validated['credit_limit'], 2);
            $client->save();

            return $client;
        });

        return response()->json([
            'success' => true,
            'message' => 'Customer credit limit added successfully.',
            'customer_id' => (int) $result->id,
            'credit_limit' => round((float) $result->credit_limit, 2),
        ]);
    }

    public function adjustOpeningBalance(Request $request, $id)
    {
        $this->authorizeForUser($request->user('api'), 'update', Client::class);

        $request->validate([
            'mode' => ['required', Rule::in(['add', 'subtract', 'set'])],
            'amount' => ['required', 'numeric'],
        ]);

        $client = Client::findOrFail($id);
        $current = (float) ($client->opening_balance ?? 0);
        $amount = (float) $request->input('amount');

        switch ($request->input('mode')) {
            case 'add':
                $new = $current + abs($amount);
                break;
            case 'subtract':
                $new = $current - abs($amount);
                break;
            case 'set':
            default:
                $new = $amount;
                break;
        }

        $client->opening_balance = round($new, 2);
        $client->save();

        return response()->json([
            'success' => true,
            'previous_opening_balance' => round($current, 2),
            'opening_balance' => round((float) $client->opening_balance, 2),
        ]);
    }

    public function salesByClient(Request $request)
    {
        $request->validate([
            'id' => 'required|integer|exists:clients,id',
            'limit' => 'sometimes|integer',
            'page' => 'sometimes|integer',
            'search' => 'sometimes|string|nullable',
        ]);

        $this->authorizeForUser($request->user('api'), 'view', Client::class);

        // Pagination
        $perPage = (int) ($request->input('limit', 10));
        $page = max(1, (int) $request->input('page', 1));
        $offSet = ($page - 1) * ($perPage > 0 ? $perPage : 0);

        $q = Sale::query()
            ->whereNull('deleted_at')
            ->with([
                'client:id,name',
                'warehouse:id,name',
                'details' => fn ($query) => $query->orderBy('id'),
                'details.product:id,name,code,deleted_at',
                'details.productVariant:id,name,code,deleted_at',
                'shipments:id,sale_id,date,Ref,status,delivery_method,driver_name',
                'shipments.items:id,shipment_id,sale_detail_id,delivery_method,driver_name,shipped_at',
            ])
            ->where('client_id', $request->id)

            // Search (Ref, statut, payment_statut, warehouse.name, client.name)
            ->when($request->filled('search'), function ($query) use ($request) {
                $s = $request->input('search');
                $query->where(function ($qr) use ($s) {
                    $qr->where('Ref', 'LIKE', "%{$s}%")
                        ->orWhere('statut', 'LIKE', "%{$s}%")
                        ->orWhere('payment_statut', 'LIKE', "%{$s}%")
                        ->orWhereHas('warehouse', function ($wq) use ($s) {
                            $wq->where('name', 'LIKE', "%{$s}%");
                        })
                        ->orWhereHas('client', function ($cq) use ($s) {
                            $cq->where('name', 'LIKE', "%{$s}%");
                        })
                        ->orWhereHas('details.product', function ($pq) use ($s) {
                            $pq->where('name', 'LIKE', "%{$s}%")
                                ->orWhere('code', 'LIKE', "%{$s}%");
                        })
                        ->orWhereHas('details.productVariant', function ($vq) use ($s) {
                            $vq->where('name', 'LIKE', "%{$s}%")
                                ->orWhere('code', 'LIKE', "%{$s}%");
                        });
                });
            });

        $totalRows = (clone $q)->count();

        if ($perPage === -1) {
            $perPage = $totalRows;
            $offSet = 0;
        }

        $rows = $q->orderByDesc('id')
            ->offset($offSet)
            ->limit($perPage)
            ->get();

        $data = [];
        foreach ($rows as $sale) {
            $shipment = $this->saleShipmentPresentation($sale);
            $item = [
                'id' => $sale->id,
                'date' => $sale->date,
                'Ref' => $sale->Ref,
                'warehouse_name' => optional($sale->warehouse)->name,
                'client_name' => optional($sale->client)->name,
                'statut' => $sale->statut,
                'GrandTotal' => $sale->GrandTotal,
                'paid_amount' => $sale->paid_amount,
                'due' => (float) $sale->GrandTotal - (float) $sale->paid_amount,
                'payment_status' => $sale->payment_statut,
                'shipping_status' => $sale->shipping_status,
                'shipment_summary' => $shipment['status'],
                'shipped_count' => $shipment['shipped_count'],
                'total_item_count' => $shipment['total_count'],
                'items' => $shipment['items'],
            ];
            $data[] = $item;
        }

        return response()->json([
            'totalRows' => $totalRows,
            'sales' => $data,
        ]);
    }

    /**
     * Present purchased lines with their physical shipment state. The sale header can
     * remain "ordered" during a partial shipment, so item records are authoritative.
     */
    private function saleShipmentPresentation(Sale $sale): array
    {
        $shipmentItems = collect();
        foreach ($sale->shipments as $shipment) {
            foreach ($shipment->items as $shipmentItem) {
                $detailId = (int) $shipmentItem->sale_detail_id;
                if (! $shipmentItems->has($detailId)) {
                    $shipmentItems->put($detailId, [
                        'item' => $shipmentItem,
                        'shipment' => $shipment,
                    ]);
                }
            }
        }

        // Legacy shipments created before per-line tracking represented every sale line.
        $legacyShipment = null;
        if ($shipmentItems->isEmpty()) {
            $legacyShipment = $sale->shipments
                ->filter(fn ($shipment) => in_array(strtolower((string) $shipment->status), ['shipped', 'delivered'], true))
                ->sortByDesc('id')
                ->first();
        }

        $items = [];
        $shippedCount = 0;
        $deliveredCount = 0;
        foreach ($sale->details as $detail) {
            $shipmentRecord = $shipmentItems->get((int) $detail->id);
            $shipment = $shipmentRecord['shipment'] ?? $legacyShipment;
            $shipmentItem = $shipmentRecord['item'] ?? null;
            $isShipped = (bool) $shipment;
            $status = $isShipped ? strtolower((string) ($shipment->status ?: 'shipped')) : 'not_shipped';
            if ($isShipped && ! in_array($status, ['shipped', 'delivered'], true)) {
                $status = 'shipped';
            }
            if ($isShipped) {
                $shippedCount++;
            }
            if ($status === 'delivered') {
                $deliveredCount++;
            }

            $product = $detail->product;
            $variant = $detail->productVariant;
            $items[] = [
                'sale_detail_id' => (int) $detail->id,
                'product_name' => trim(($product->name ?? 'Deleted product').($variant ? ' - '.$variant->name : '')),
                'product_code' => (string) ($variant->code ?? $product->code ?? ''),
                'quantity' => (float) $detail->quantity,
                'rate' => (float) $detail->price,
                'line_amount' => (float) $detail->total,
                'shipment_status' => $status,
                'shipment_ref' => (string) ($shipment->Ref ?? ''),
                'shipped_at' => $shipmentItem && $shipmentItem->shipped_at
                    ? $shipmentItem->shipped_at->toDateTimeString()
                    : ($shipment->date ?? null),
                'delivery_method' => (string) ($shipmentItem->delivery_method ?? $shipment->delivery_method ?? ''),
                'driver_name' => (string) ($shipmentItem->driver_name ?? $shipment->driver_name ?? ''),
            ];
        }

        $totalCount = count($items);
        if ($totalCount > 0 && $shippedCount === $totalCount) {
            $status = $deliveredCount === $totalCount ? 'delivered' : 'shipped';
        } elseif ($shippedCount > 0) {
            $status = 'partially_shipped';
        } else {
            $headerStatus = strtolower((string) $sale->shipping_status);
            $status = in_array($headerStatus, ['packed', 'cancelled', 'canceled'], true)
                ? $headerStatus
                : 'not_shipped';
        }

        return [
            'status' => $status,
            'shipped_count' => $shippedCount,
            'total_count' => $totalCount,
            'items' => $items,
        ];
    }

    /**
     * GET /api/reports/payments_client
     * Params: id (client_id, required), limit, page, search
     * Returns: { totalRows, payments: [] }
     */
    public function paymentsByClient(Request $request)
    {
        $request->validate([
            'id' => 'required|integer|exists:clients,id',
            'limit' => 'sometimes|integer',
            'page' => 'sometimes|integer',
            'search' => 'sometimes|string|nullable',
        ]);

        $this->authorizeForUser($request->user('api'), 'view', Client::class);

        $perPage = (int) ($request->input('limit', 10));
        $page = max(1, (int) $request->input('page', 1));
        $offSet = ($page - 1) * ($perPage > 0 ? $perPage : 0);

        // Get sales payments
        $salesPaymentsQuery = DB::table('payment_sales')
            ->whereNull('payment_sales.deleted_at')
            ->join('sales', 'payment_sales.sale_id', '=', 'sales.id')
            ->whereNull('sales.deleted_at')
            ->join('payment_methods', 'payment_sales.payment_method_id', '=', 'payment_methods.id')
            ->where('sales.client_id', $request->id)
            ->when($request->filled('search'), function ($query) use ($request) {
                $s = $request->input('search');
                $query->where(function ($qr) use ($s) {
                    $qr->where('payment_sales.Ref', 'LIKE', "%{$s}%")
                        ->orWhere('payment_sales.date', 'LIKE', "%{$s}%")
                        ->orWhere('payment_sales.allocation_reference', 'LIKE', "%{$s}%")
                        ->orWhere('payment_sales.source_sale_ref', 'LIKE', "%{$s}%")
                        ->orWhere('sales.Ref', 'LIKE', "%{$s}%")
                        ->orWhere('payment_methods.name', 'LIKE', "%{$s}%");
                });
            })
            ->select(
                'payment_sales.id',
                'payment_sales.date',
                'payment_sales.Ref as Ref',
                'sales.id as sale_id',
                'sales.Ref as Sale_Ref',
                'payment_methods.name as payment_method',
                'payment_sales.montant',
                'payment_sales.allocation_reference',
                'payment_sales.source_sale_id',
                'payment_sales.source_sale_ref',
                'payment_sales.allocation_type',
                'payment_sales.allocation_sequence',
                DB::raw("'sale' as payment_type")
            );

        $salesPayments = $salesPaymentsQuery->get()->map(function ($item) {
            return (array) $item;
        });

        // Get opening balance payments
        $openingBalancePaymentsQuery = DB::table('client_opening_balance_payments')
            ->whereNull('client_opening_balance_payments.deleted_at')
            ->join('payment_methods', 'client_opening_balance_payments.payment_method_id', '=', 'payment_methods.id')
            ->where('client_opening_balance_payments.client_id', $request->id)
            ->when($request->filled('search'), function ($query) use ($request) {
                $s = $request->input('search');
                $query->where(function ($qr) use ($s) {
                    $qr->where('client_opening_balance_payments.Ref', 'LIKE', "%{$s}%")
                        ->orWhere('client_opening_balance_payments.date', 'LIKE', "%{$s}%")
                        ->orWhere('payment_methods.name', 'LIKE', "%{$s}%");
                });
            })
            ->select(
                'client_opening_balance_payments.id',
                'client_opening_balance_payments.date',
                'client_opening_balance_payments.Ref as Ref',
                DB::raw("NULL as sale_id"),
                DB::raw("NULL as Sale_Ref"),
                'payment_methods.name as payment_method',
                'client_opening_balance_payments.montant',
                DB::raw("NULL as allocation_reference"),
                DB::raw("NULL as source_sale_id"),
                DB::raw("NULL as source_sale_ref"),
                DB::raw("NULL as allocation_type"),
                DB::raw("NULL as allocation_sequence"),
                DB::raw("'opening_balance' as payment_type")
            );

        $openingBalancePayments = $openingBalancePaymentsQuery->get()->map(function ($item) {
            return (array) $item;
        });

        // Combine and sort all payments
        $allPayments = $salesPayments->merge($openingBalancePayments)
            ->sortByDesc('id')
            ->values()
            ->all();

        $totalRows = count($allPayments);

        if ($perPage === -1) {
            $perPage = $totalRows;
            $offSet = 0;
        }

        // Get paginated results
        $rows = collect($allPayments)
            ->slice($offSet, $perPage)
            ->values()
            ->all();

        return response()->json([
            'payments' => $rows,
            'totalRows' => $totalRows,
        ]);
    }

    /**
     * Minimal previous-balance data for the Create Sale customer selector.
     */
    public function saleBalance(Request $request, $id, CustomerCreditService $creditService)
    {
        $user = $request->user('api');
        if (! $user || (! $user->can('create', Sale::class) && ! $user->can('update', Sale::class) && ! $user->can('updateOrder', Sale::class))) {
            $this->authorizeForUser($user, 'create', Sale::class);
        }

        $client = Client::query()
            ->select(
                'id', 'code', 'name', 'phone', 'email', 'company_name',
                'city', 'country', 'adresse', 'tax_number',
                'is_royalty_eligible', 'points', 'opening_balance', 'credit_limit'
            )
            ->whereNull('deleted_at')
            ->findOrFail($id);

        $today = Carbon::today(config('app.timezone'))->toDateString();

        $sales = Sale::query()
            ->whereNull('deleted_at')
            ->where('client_id', $client->id)
            ->where('statut', 'completed')
            ->whereRaw('(GrandTotal - paid_amount) > 0.009')
            ->orderBy('date')
            ->orderBy('id')
            ->get(['id', 'Ref', 'date', 'GrandTotal', 'paid_amount', 'statut', 'payment_statut', 'credit_due_date']);

        $invoices = $sales->map(function (Sale $sale) use ($today) {
            $due = round(max(0, (float) $sale->GrandTotal - (float) $sale->paid_amount), 2);
            $dueDate = $sale->credit_due_date ? Carbon::parse($sale->credit_due_date)->toDateString() : null;
            return [
                'id' => (int) $sale->id,
                'reference' => (string) $sale->Ref,
                'date' => $sale->date ? Carbon::parse($sale->date)->toDateString() : null,
                'grand_total' => round((float) $sale->GrandTotal, 2),
                'paid_amount' => round((float) $sale->paid_amount, 2),
                'outstanding_amount' => $due,
                'credit_due_date' => $dueDate,
                'is_overdue' => $due > 0.009 && $dueDate !== null && $dueDate < $today,
            ];
        })->filter(function (array $invoice) {
            return $invoice['outstanding_amount'] > 0.009;
        })->values();

        $recentInvoices = Sale::query()
            ->whereNull('deleted_at')
            ->where('client_id', $client->id)
            ->whereNotIn('statut', ['cancelled', 'canceled', 'voided'])
            ->orderBy('date', 'desc')
            ->orderBy('id', 'desc')
            ->limit(10)
            ->get(['id', 'Ref', 'date', 'GrandTotal', 'paid_amount', 'statut', 'payment_statut', 'credit_due_date'])
            ->map(function (Sale $sale) use ($today) {
                $due = round(max(0, (float) $sale->GrandTotal - (float) $sale->paid_amount), 2);
                $dueDate = $sale->credit_due_date ? Carbon::parse($sale->credit_due_date)->toDateString() : null;
                return [
                    'id' => (int) $sale->id,
                    'reference' => (string) $sale->Ref,
                    'date' => $sale->date ? Carbon::parse($sale->date)->toDateString() : null,
                    'statut' => (string) $sale->statut,
                    'payment_statut' => (string) $sale->payment_statut,
                    'grand_total' => round((float) $sale->GrandTotal, 2),
                    'paid_amount' => round((float) $sale->paid_amount, 2),
                    'due' => $due,
                    'credit_due_date' => $dueDate,
                    'is_overdue' => $due > 0.009 && $dueDate !== null && $dueDate < $today,
                ];
            })
            ->values();

        $returnTotals = DB::table('sale_returns')
            ->whereNull('deleted_at')
            ->where('client_id', $client->id)
            ->selectRaw('COALESCE(SUM(GrandTotal), 0) AS total_amount, COALESCE(SUM(paid_amount), 0) AS total_paid')
            ->first();
        $returnDue = round(max(0, (float) ($returnTotals->total_amount ?? 0) - (float) ($returnTotals->total_paid ?? 0)), 2);

        $openingBalance = round(max(0, (float) ($client->opening_balance ?? 0)), 2);
        $invoiceBalance = round((float) $invoices->sum('outstanding_amount'), 2);
        $previousBalance = round($openingBalance + $invoiceBalance, 2);
        $netBalance = round($previousBalance - $returnDue, 2);

        $creditInfo = $creditService->availableCredit($client);
        $overdueInvoices = $creditService->overdueInvoices($client);

        return response()->json([
            'customer' => [
                'id' => (int) $client->id,
                'code' => $client->code,
                'name' => (string) ($client->name ?? ''),
                'phone' => (string) ($client->display_phone ?: ($client->phone ?? '')),
                'email' => (string) ($client->email ?? ''),
                'company_name' => (string) ($client->company_name ?? ''),
                'city' => (string) ($client->city ?? ''),
                'country' => (string) ($client->country ?? ''),
                'adresse' => (string) ($client->adresse ?? ''),
                'tax_number' => (string) ($client->tax_number ?? ''),
                'points' => round((float) ($client->points ?? 0), 2),
                'is_royalty_eligible' => (bool) $client->is_royalty_eligible,
            ],
            'credit_limit' => $creditInfo['credit_limit'],
            'available_credit' => $creditInfo['available_credit'],
            'opening_balance' => $openingBalance,
            'invoice_balance' => $invoiceBalance,
            'previous_balance' => $previousBalance,
            'return_due' => $returnDue,
            'net_balance' => $netBalance,
            'credit_balance' => $creditInfo['current_usage'],
            'overdue_count' => $overdueInvoices->count(),
            'overdue_amount' => round((float) $overdueInvoices->sum('outstanding_amount'), 2),
            'invoices' => $invoices,
            'recent_invoices' => $recentInvoices,
        ]);
    }

    /**
     * GET /api/clients/{id}/brief
     * Minimal client info for the ledger header.
     */
    public function clientBrief(Request $request, $id)
    {
        $this->authorizeForUser($request->user('api'), 'view', Client::class);

        $client = Client::query()
            ->select('id', 'name', 'email', 'phone', 'code', 'adresse', 'country', 'city', 'state', 'zip', 'tax_number', 'opening_balance', 'credit_limit')
            ->whereNull('deleted_at')
            ->findOrFail($id);

        // -------- SALES TOTALS --------
        $total_amount = DB::table('sales')
            ->whereNull('deleted_at')
            ->whereNotIn('statut', ['cancelled', 'canceled'])
            ->where('client_id', $client->id)
            ->sum('GrandTotal');

        $total_paid = DB::table('sales')
            ->whereNull('deleted_at')
            ->whereNotIn('statut', ['cancelled', 'canceled'])
            ->where('client_id', $client->id)
            ->sum('paid_amount');

        $sale_due = $total_amount - $total_paid;

        // -------- RETURNS TOTALS --------
        $total_amount_return = DB::table('sale_returns')
            ->whereNull('deleted_at')
            ->where('client_id', $client->id)
            ->sum('GrandTotal');

        $total_paid_return = DB::table('sale_returns')
            ->whereNull('deleted_at')
            ->where('client_id', $client->id)
            ->sum('paid_amount');

        $return_due = $total_amount_return - $total_paid_return;

        // -------- PAYMENTS TOTALS --------

        $payments_total = DB::table('payment_sales')
            ->join('sales', 'payment_sales.sale_id', '=', 'sales.id')
            ->whereNull('payment_sales.deleted_at')
            ->whereNull('sales.deleted_at')
            ->where('sales.client_id', $client->id)
            ->sum('payment_sales.montant');

        // -------- ATTACH STATS TO CLIENT --------
        $client->salesGrand = $total_amount;
        $client->salesPaid = $total_paid;
        $client->sale_due = $sale_due;
        $client->return_due = $return_due;
        $client->paymentsTotal = $payments_total;
        $client->netBalance = ($client->opening_balance ?? 0) + $sale_due - $return_due;
        $client->credit_summary = app(\App\Services\CustomerCreditService::class)->summary($client);

        return response()->json($client);
    }

    public function export(Request $request)
    {
        $request->validate([
            'id' => 'required|integer|exists:clients,id',
        ]);

        $this->authorizeForUser($request->user('api'), 'view', Client::class);

        $client = Client::select('id', 'name', 'email', 'phone', 'code', 'adresse', 'country', 'city', 'state', 'zip', 'tax_number', 'opening_balance', 'credit_limit')
            ->whereNull('deleted_at')
            ->findOrFail($request->id);

        // ---------------- GLOBAL TOTALS ----------------
        $total_amount = DB::table('sales')
            ->whereNull('deleted_at')
            ->whereNotIn('statut', ['cancelled', 'canceled'])
            ->where('client_id', $client->id)
            ->sum('GrandTotal');

        $total_paid = DB::table('sales')
            ->whereNull('deleted_at')
            ->whereNotIn('statut', ['cancelled', 'canceled'])
            ->where('client_id', $client->id)
            ->sum('paid_amount');

        $sale_due = $total_amount - $total_paid;

        $total_amount_return = DB::table('sale_returns')
            ->whereNull('deleted_at')
            ->where('client_id', $client->id)
            ->sum('GrandTotal');

        $total_paid_return = DB::table('sale_returns')
            ->whereNull('deleted_at')
            ->where('client_id', $client->id)
            ->sum('paid_amount');

        $return_due = $total_amount_return - $total_paid_return;

        $payments_total = DB::table('payment_sales')
            ->join('sales', 'payment_sales.sale_id', '=', 'sales.id')
            ->whereNull('payment_sales.deleted_at')
            ->whereNull('sales.deleted_at')
            ->where('sales.client_id', $client->id)
            ->sum('payment_sales.montant');

        $quotations_total = DB::table('quotations')
            ->whereNull('deleted_at')
            ->where('client_id', $client->id)
            ->sum('GrandTotal');

        // Attach stats to client
        $client->salesGrand = $total_amount;
        $client->salesPaid = $total_paid;
        $client->sale_due = $sale_due;
        $client->return_due = $return_due;
        $client->paymentsTotal = $payments_total;
        $client->quotationsTotal = $quotations_total;
        $client->netBalance = ($client->opening_balance ?? 0) + $sale_due - $return_due;

        // ---------------- FULL DATA (NO FILTERS) ----------------
        $sales = Sale::with('warehouse:id,name')
            ->whereNull('deleted_at')
            ->where('client_id', $client->id)
            ->orderByDesc('id')->get();

        // Get sales payments
        $salesPayments = DB::table('payment_sales')
            ->join('sales', 'payment_sales.sale_id', '=', 'sales.id')
            ->join('payment_methods', 'payment_sales.payment_method_id', '=', 'payment_methods.id')
            ->whereNull('payment_sales.deleted_at')
            ->where('sales.client_id', $client->id)
            ->select(
                'payment_sales.date',
                'payment_sales.Ref',
                'sales.id as sale_id',
                'sales.Ref as Sale_Ref',
                'payment_methods.name as payment_method',
                'payment_sales.montant',
                'payment_sales.allocation_reference',
                'payment_sales.source_sale_id',
                'payment_sales.source_sale_ref',
                'payment_sales.allocation_type',
                'payment_sales.allocation_sequence',
                DB::raw("'sale' as payment_type")
            )
            ->orderByDesc('payment_sales.id')->get();

        // Get opening balance payments
        $openingBalancePayments = DB::table('client_opening_balance_payments')
            ->join('payment_methods', 'client_opening_balance_payments.payment_method_id', '=', 'payment_methods.id')
            ->whereNull('client_opening_balance_payments.deleted_at')
            ->where('client_opening_balance_payments.client_id', $client->id)
            ->select(
                'client_opening_balance_payments.date',
                'client_opening_balance_payments.Ref',
                DB::raw("NULL as sale_id"),
                DB::raw("NULL as Sale_Ref"),
                'payment_methods.name as payment_method',
                'client_opening_balance_payments.montant',
                DB::raw("NULL as allocation_reference"),
                DB::raw("NULL as source_sale_id"),
                DB::raw("NULL as source_sale_ref"),
                DB::raw("NULL as allocation_type"),
                DB::raw("NULL as allocation_sequence"),
                DB::raw("'opening_balance' as payment_type")
            )
            ->orderByDesc('client_opening_balance_payments.id')->get();

        // Combine both payment types
        $payments = $salesPayments->merge($openingBalancePayments)
            ->sortByDesc(function($payment) {
                return $payment->date;
            })
            ->values();

        $quotations = Quotation::with('warehouse:id,name')
            ->whereNull('deleted_at')
            ->where('client_id', $client->id)
            ->orderByDesc('id')->get();

        $returns = SaleReturn::with(['warehouse:id,name', 'sale:id,Ref'])
            ->whereNull('deleted_at')
            ->where('client_id', $client->id)
            ->orderByDesc('id')->get();

        // ---------------- PDF ----------------
        $settings = Setting::where('deleted_at', '=', null)->first();
        $statement = app(\App\Services\CustomerLedgerPdfService::class)->build($client);
        $html = view('pdf.customer_ledger_detail', compact('client', 'settings', 'statement'))->render();

        $arabic = new Arabic;
        $p = $arabic->arIdentify($html);
        for ($i = count($p) - 1; $i >= 0; $i -= 2) {
            $utf8ar = $arabic->utf8Glyphs(substr($html, $p[$i - 1], $p[$i] - $p[$i - 1]));
            $html = substr_replace($html, $utf8ar, $p[$i - 1], $p[$i] - $p[$i - 1]);
        }

        $pdf = \PDF::loadHTML($html, 'UTF-8')->setPaper('a4', 'landscape');

        return $pdf->download("customer_ledger_{$client->id}.pdf");
    }

    // ---------- Quotations ----------
    public function quotationsByClient(Request $request)
    {
        $request->validate([
            'id' => 'required|integer|exists:clients,id',
            'limit' => 'sometimes|integer',
            'page' => 'sometimes|integer',
            'search' => 'sometimes|string|nullable',
        ]);

        $this->authorizeForUser($request->user('api'), 'view', Client::class);

        $perPage = (int) ($request->input('limit', 10));
        $page = max(1, (int) $request->input('page', 1));
        $offSet = ($page - 1) * ($perPage > 0 ? $perPage : 0);

        $q = Quotation::query()
            ->with('client:id,name', 'warehouse:id,name')
            ->whereNull('deleted_at')
            ->where('client_id', $request->id)
            ->when($request->filled('search'), function ($query) use ($request) {
                $s = $request->input('search');
                $query->where(function ($qr) use ($s) {
                    $qr->where('Ref', 'LIKE', "%{$s}%")
                        ->orWhere('statut', 'LIKE', "%{$s}%")
                        ->orWhereHas('warehouse', fn ($wq) => $wq->where('name', 'LIKE', "%{$s}%"))
                        ->orWhereHas('client', fn ($cq) => $cq->where('name', 'LIKE', "%{$s}%"));
                });
            });

        $totalRows = (clone $q)->count();

        if ($perPage === -1) {
            $perPage = $totalRows;
            $offSet = 0;
        }

        $rows = $q->orderByDesc('id')
            ->offset($offSet)
            ->limit($perPage)
            ->get();

        $data = [];
        foreach ($rows as $Quotation) {
            $data[] = [
                'id' => $Quotation->id,
                'date' => $Quotation->date,
                'Ref' => $Quotation->Ref,
                'statut' => $Quotation->statut,
                'warehouse_name' => optional($Quotation->warehouse)->name,
                'client_name' => optional($Quotation->client)->name,
                'GrandTotal' => $Quotation->GrandTotal,
            ];
        }

        return response()->json([
            'quotations' => $data,
            'totalRows' => $totalRows,
        ]);
    }

    // ---------- Returns ----------
    public function returnsByClient(Request $request)
    {
        $request->validate([
            'id' => 'required|integer|exists:clients,id',
            'limit' => 'sometimes|integer',
            'page' => 'sometimes|integer',
            'search' => 'sometimes|string|nullable',
        ]);

        $this->authorizeForUser($request->user('api'), 'view', Client::class);

        $perPage = (int) ($request->input('limit', 10));
        $page = max(1, (int) $request->input('page', 1));
        $offSet = ($page - 1) * ($perPage > 0 ? $perPage : 0);

        $q = SaleReturn::query()
            ->with('sale:id,Ref', 'client:id,name', 'warehouse:id,name')
            ->whereNull('deleted_at')
            ->where('client_id', $request->id)
            ->when($request->filled('search'), function ($query) use ($request) {
                $s = $request->input('search');
                $query->where(function ($qr) use ($s) {
                    $qr->where('Ref', 'LIKE', "%{$s}%")
                        ->orWhere('statut', 'LIKE', "%{$s}%")
                        ->orWhere('payment_statut', 'LIKE', "%{$s}%")
                        ->orWhereHas('client', fn ($cq) => $cq->where('name', 'LIKE', "%{$s}%"))
                        ->orWhereHas('sale', fn ($sq) => $sq->where('Ref', 'LIKE', "%{$s}%"))
                        ->orWhereHas('warehouse', fn ($wq) => $wq->where('name', 'LIKE', "%{$s}%"));
                });
            });

        $totalRows = (clone $q)->count();

        if ($perPage === -1) {
            $perPage = $totalRows;
            $offSet = 0;
        }

        $rows = $q->orderByDesc('id')
            ->offset($offSet)
            ->limit($perPage)
            ->get();

        $data = [];
        foreach ($rows as $r) {
            $data[] = [
                'id' => $r->id,
                'Ref' => $r->Ref,
                'date' => $r->date,
                'statut' => $r->statut,
                'client_name' => optional($r->client)->name,
                'sale_ref' => $r->sale ? $r->sale->Ref : '---',
                'sale_id' => $r->sale ? $r->sale->id : null,
                'warehouse_name' => optional($r->warehouse)->name,
                'GrandTotal' => $r->GrandTotal,
                'paid_amount' => $r->paid_amount,
                'due' => (float) $r->GrandTotal - (float) $r->paid_amount,
                'payment_status' => $r->payment_statut,
            ];
        }

        return response()->json([
            'totalRows' => $totalRows,
            'returns' => $data,
        ]);
    }

    /**
     * GET /api/payment_returns_client
     * Params: id (client_id, required), limit, page, search
     * Returns: { totalRows, payment_returns: [] }
     */
    public function paymentReturnsByClient(Request $request)
    {
        $request->validate([
            'id' => 'required|integer|exists:clients,id',
            'limit' => 'sometimes|integer',
            'page' => 'sometimes|integer',
            'search' => 'sometimes|string|nullable',
        ]);

        $this->authorizeForUser($request->user('api'), 'view', Client::class);

        $perPage = (int) ($request->input('limit', 10));
        $page = max(1, (int) $request->input('page', 1));
        $offSet = ($page - 1) * ($perPage > 0 ? $perPage : 0);

        $q = DB::table('payment_sale_returns')
            ->whereNull('payment_sale_returns.deleted_at')
            ->join('sale_returns', 'payment_sale_returns.sale_return_id', '=', 'sale_returns.id')
            ->join('payment_methods', 'payment_sale_returns.payment_method_id', '=', 'payment_methods.id')
            ->where('sale_returns.client_id', $request->id)
            ->when($request->filled('search'), function ($query) use ($request) {
                $s = $request->input('search');
                $query->where(function ($qr) use ($s) {
                    $qr->where('payment_sale_returns.Ref', 'LIKE', "%{$s}%")
                        ->orWhere('payment_sale_returns.date', 'LIKE', "%{$s}%")
                        ->orWhere('payment_methods.name', 'LIKE', "%{$s}%")
                        ->orWhere('sale_returns.Ref', 'LIKE', "%{$s}%");
                });
            })
            ->select(
                'payment_sale_returns.id',
                'payment_sale_returns.date',
                'payment_sale_returns.Ref',
                'sale_returns.Ref as Sale_Return_Ref',
                'payment_methods.name as payment_method',
                'payment_sale_returns.montant'
            );

        $totalRows = (clone $q)->count();

        if ($perPage === -1) {
            $perPage = $totalRows;
            $offSet = 0;
        }

        $rows = $q->orderByDesc('payment_sale_returns.id')
            ->offset($offSet)
            ->limit($perPage)
            ->get();

        return response()->json([
            'payment_returns' => $rows,
            'totalRows' => $totalRows,
        ]);
    }
}
