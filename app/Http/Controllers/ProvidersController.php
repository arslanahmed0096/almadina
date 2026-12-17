<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\Category;
use App\Models\PaymentMethod;
use App\Models\PaymentPurchase;
use App\Models\PaymentPurchaseReturns;
use App\Models\Provider;
use App\Models\ProviderPaymentOpeningBalance;
use App\Models\Purchase;
use App\Models\PurchaseReturn;
use App\Models\Setting;
use App\utils\helpers;
use Carbon\Carbon;
use DB;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Maatwebsite\Excel\Facades\Excel;

class ProvidersController extends BaseController
{
    // ----------- Get ALL Suppliers-------\\

    public function index(request $request)
    {
        $this->authorizeForUser($request->user('api'), 'view', Provider::class);

        // How many items do you want to display.
        $perPage = $request->limit;
        $pageStart = \Request::get('page', 1);
        // Start displaying items from this number;
        $offSet = ($pageStart * $perPage) - $perPage;
        $order = $request->get('SortField', 'id');
        $dir = strtolower($request->get('SortType', 'desc'));
        if (! in_array($dir, ['asc', 'desc'], true)) {
            $dir = 'desc';
        }

        $sortableFields = [
            'id',
            'code',
            'name',
            'phone',
            'email',
            'account_title',
            'city',
            'tax_number',
            'due',
            'return_Due',
        ];
        if (! in_array($order, $sortableFields, true)) {
            $order = 'id';
        }
        $helpers = new helpers;
        // Filter fields With Params to retrieve
        $columns = [0 => 'name', 1 => 'code', 2 => 'phone', 3 => 'email'];
        $param = [0 => 'like', 1 => 'like', 2 => 'like', 3 => 'like'];
        $data = [];

        $providers = Provider::where('deleted_at', '=', null);

        if (in_array($order, ['due', 'return_Due'], true)) {
            $providers->select('providers.*')
                ->selectSub(function ($query) {
                    $query->from('purchases')
                        ->selectRaw('COALESCE(SUM(GrandTotal), 0) - COALESCE(SUM(paid_amount), 0)')
                        ->whereNull('deleted_at')
                        ->where('statut', 'received')
                        ->whereColumn('provider_id', 'providers.id');
                }, 'purchase_due_sort')
                ->selectSub(function ($query) {
                    $query->from('purchase_returns')
                        ->selectRaw('COALESCE(SUM(GrandTotal), 0) - COALESCE(SUM(paid_amount), 0)')
                        ->whereNull('deleted_at')
                        ->whereColumn('provider_id', 'providers.id');
                }, 'purchase_return_due_sort');
        }

        // Multiple Filter
        $Filtred = $helpers->filter($providers, $columns, $param, $request)
        // Search With Multiple Param
            ->where(function ($query) use ($request) {
                return $query->when($request->filled('search'), function ($query) use ($request) {
                    return $query->where('name', 'LIKE', "%{$request->search}%")
                        ->orWhere('account_title', 'LIKE', "%{$request->search}%")
                        ->orWhere('code', 'LIKE', "%{$request->search}%")
                        ->orWhere('phone', 'LIKE', "%{$request->search}%")
                        ->orWhere('email', 'LIKE', "%{$request->search}%");
                });
            });
        $totalRows = $Filtred->count();
        if ($perPage == '-1') {
            $perPage = $totalRows;
        }
        $providers = $Filtred->offset($offSet)
            ->limit($perPage);

        if ($order === 'due') {
            $providers->orderBy('purchase_due_sort', $dir);
        } elseif ($order === 'return_Due') {
            $providers->orderBy('purchase_return_due_sort', $dir);
        } elseif (in_array($order, ['code', 'name', 'phone', 'email', 'account_title', 'city', 'tax_number'], true)) {
            $providers->orderByRaw('LOWER('.$order.') '.$dir);
        } else {
            $providers->orderBy($order, $dir);
        }

        $providers = $providers->get();

        foreach ($providers as $provider) {

            $item['total_amount'] = DB::table('purchases')
                ->where('deleted_at', '=', null)
                ->where('statut', 'received')
                ->where('provider_id', $provider->id)
                ->sum('GrandTotal');

            $item['total_paid'] = DB::table('purchases')
                ->where('deleted_at', '=', null)
                ->where('statut', 'received')
                ->where('provider_id', $provider->id)
                ->sum('paid_amount');

            $item['due'] = $item['total_amount'] - $item['total_paid'];

            $item['total_amount_return'] = DB::table('purchase_returns')
                ->where('deleted_at', '=', null)
                ->where('provider_id', $provider->id)
                ->sum('GrandTotal');

            $item['total_paid_return'] = DB::table('purchase_returns')
                ->where('deleted_at', '=', null)
                ->where('provider_id', $provider->id)
                ->sum('paid_amount');

            $item['return_Due'] = $item['total_amount_return'] - $item['total_paid_return'];

            $item['id'] = $provider->id;
            $item['name'] = $provider->name;
            $item['phone'] = $provider->phone;
            $item['tax_number'] = $provider->tax_number;
            $item['tax_status'] = $provider->tax_status ?: 'non_gst';
            $item['strn_number'] = $provider->strn_number;
            $item['ntn_number'] = $provider->ntn_number;
            $item['account_title'] = $provider->account_title ?? null;
            $item['code'] = $provider->code;
            $item['email'] = $provider->email;
            $item['country'] = $provider->country;
            $item['city'] = $provider->city;
            $item['adresse'] = $provider->adresse;
            $item['opening_balance'] = round((float) ($provider->opening_balance ?? 0), 2);
            $item['opening_balance_date'] = optional($provider->opening_balance_date)->format('Y-m-d');
            $data[] = $item;
        }

        $company_info = Setting::where('deleted_at', '=', null)->first();
        $accounts = Account::where('deleted_at', '=', null)->orderBy('id', 'desc')->get(['id', 'account_name']);
        $payment_methods = PaymentMethod::whereNull('deleted_at')->get(['id', 'name']);

        return response()->json([
            'providers' => $data,
            'company_info' => $company_info,
            'totalRows' => $totalRows,
            'accounts' => $accounts,
            'payment_methods' => $payment_methods,
        ]);
    }

    // ----------- Store new Supplier -------\\

    public function categoryOptions(Request $request)
    {
        $user = $request->user('api');
        abort_unless(
            $user && ($user->can('create', Provider::class) || $user->can('update', Provider::class)),
            403
        );

        return response()->json([
            'categories' => Category::whereNull('deleted_at')
                ->orderBy('name')
                ->get(['id', 'name']),
            'discounts' => \App\Models\PurchaseDiscount::whereNull('deleted_at')
                ->where('status', 'active')
                ->orderBy('name')
                ->get(['id', 'name']),
        ]);
    }

    public function store(Request $request)
    {
        $this->authorizeForUser($request->user('api'), 'create', Provider::class);
        if ($request->has('opening_balance')) {
            $this->authorizeForUser($request->user('api'), 'supplier_opening_balance', Provider::class);
        }

        $validated = $request->validate([
            'name' => 'required',
            'tax_status' => 'nullable|in:gst,non_gst',
            'opening_balance' => 'nullable|numeric|min:0',
            'credit_terms_mode' => 'nullable|in:invoice,category',
            'credit_days' => 'nullable|integer|in:5,10,15,20,30',
            'category_ids' => 'required_if:credit_terms_mode,category|array',
            'category_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('categories', 'id')->whereNull('deleted_at'),
            ],
            'category_credit_days' => 'nullable|array',
            'category_credit_days.*' => 'nullable|integer|in:5,10,15,20,30',
            'on_invoice_discount_ids' => 'nullable|array',
            'on_invoice_discount_ids.*' => 'integer',
            'further_discount_ids' => 'nullable|array',
            'further_discount_ids.*' => 'integer',
        ]);
        $taxStatus = $validated['tax_status'] ?? 'non_gst';

        $provider = DB::transaction(function () use ($request, $validated, $taxStatus) {
            $provider = Provider::create([
                'name' => $request['name'],
                'code' => $this->getNumberOrder(),
                'account_title' => $request['account_title'] ?? null,
                'adresse' => $request['adresse'],
                'phone' => $request['phone'],
                'email' => $request['email'],
                'country' => $request['country'],
                'city' => $request['city'],
                'tax_number' => $request['tax_number'],
                'tax_status' => $taxStatus,
                'strn_number' => $taxStatus === 'gst' ? $request['strn_number'] : null,
                'ntn_number' => $taxStatus === 'gst' ? $request['ntn_number'] : null,
                'opening_balance' => $request['opening_balance'] ?? 0,
                'credit_limit' => $request['credit_limit'] ?? 0,
                'credit_terms_mode' => $validated['credit_terms_mode'] ?? 'invoice',
                'credit_days' => $validated['credit_days'] ?? 15,
            ]);

            $provider->categories()->sync($this->categoryTermsPayload(
                $validated['category_ids'] ?? [],
                $validated['category_credit_days'] ?? [],
                (int) ($validated['credit_days'] ?? 15)
            ));

            $this->syncSupplierDiscounts(
                (int) $provider->id,
                is_array($request->input('on_invoice_discount_ids')) ? $request->input('on_invoice_discount_ids') : [],
                is_array($request->input('further_discount_ids')) ? $request->input('further_discount_ids') : []
            );

            return $provider->load('categories:id,name');
        });

        return response()->json([
            'success' => true,
            'id' => $provider->id,
            'provider' => $provider
        ]);

    }

    // ------------ function show -----------\\

    public function show($id)
    {
        $this->authorizeForUser(request()->user('api'), 'view', Provider::class);

        $provider = Provider::with('categories:id,name')
            ->where('deleted_at', '=', null)
            ->findOrFail($id);

        $supplierDiscounts = $this->loadSupplierDiscounts((int) $provider->id);

        return response()->json([
            'provider' => $provider,
            'category_ids' => $provider->categories->pluck('id')->values(),
            'category_credit_days' => $provider->categories->mapWithKeys(fn ($category) => [
                $category->id => $category->pivot->credit_days,
            ]),
            'on_invoice_discount_ids' => $supplierDiscounts['on_invoice'],
            'further_discount_ids' => $supplierDiscounts['further_discount'],
        ]);

    }

    public function updateOpeningBalance(Request $request, $id)
    {
        $this->authorizeForUser($request->user('api'), 'supplier_opening_balance', Provider::class);

        $validated = $request->validate([
            'opening_balance' => ['required', 'numeric', 'min:0', 'decimal:0,2'],
            'date' => ['required', 'date_format:Y-m-d'],
        ]);

        $provider = DB::transaction(function () use ($id, $validated) {
            $provider = Provider::whereNull('deleted_at')->lockForUpdate()->findOrFail($id);
            $provider->opening_balance = round((float) $validated['opening_balance'], 2);
            $provider->opening_balance_date = $validated['date'];
            $provider->save();

            return $provider;
        });

        return response()->json([
            'success' => true,
            'provider_id' => (int) $provider->id,
            'opening_balance' => round((float) $provider->opening_balance, 2),
            'opening_balance_date' => optional($provider->opening_balance_date)->format('Y-m-d'),
        ]);
    }

    // ----------- Update Supplier-------\\

    public function update(Request $request, $id)
    {
        $this->authorizeForUser($request->user('api'), 'update', Provider::class);
        if ($request->has('opening_balance')) {
            $this->authorizeForUser($request->user('api'), 'supplier_opening_balance', Provider::class);
        }

        $validated = $request->validate([
            'name' => 'required',
            'tax_status' => 'nullable|in:gst,non_gst',
            'opening_balance' => 'nullable|numeric|min:0',
            'credit_terms_mode' => 'nullable|in:invoice,category',
            'credit_days' => 'nullable|integer|in:5,10,15,20,30',
            'category_ids' => 'required_if:credit_terms_mode,category|array',
            'category_ids.*' => [
                'integer',
                'distinct',
                Rule::exists('categories', 'id')->whereNull('deleted_at'),
            ],
            'category_credit_days' => 'nullable|array',
            'category_credit_days.*' => 'nullable|integer|in:5,10,15,20,30',
            'on_invoice_discount_ids' => 'nullable|array',
            'on_invoice_discount_ids.*' => 'integer',
            'further_discount_ids' => 'nullable|array',
            'further_discount_ids.*' => 'integer',
        ]);
        $taxStatus = $validated['tax_status'] ?? 'non_gst';

        DB::transaction(function () use ($request, $validated, $taxStatus, $id) {
            $provider = Provider::whereNull('deleted_at')->findOrFail($id);
            $attributes = [
                'name' => $request['name'],
                'account_title' => $request['account_title'] ?? null,
                'adresse' => $request['adresse'],
                'phone' => $request['phone'],
                'email' => $request['email'],
                'country' => $request['country'],
                'city' => $request['city'],
                'tax_number' => $request['tax_number'],
                'tax_status' => $taxStatus,
                'strn_number' => $taxStatus === 'gst' ? $request['strn_number'] : null,
                'ntn_number' => $taxStatus === 'gst' ? $request['ntn_number'] : null,
                'credit_limit' => $request->input('credit_limit', 0),
                'credit_terms_mode' => $validated['credit_terms_mode'] ?? 'invoice',
                'credit_days' => $validated['credit_days'] ?? 15,
            ];
            if ($request->has('opening_balance')) {
                $attributes['opening_balance'] = $request->input('opening_balance');
            }
            $provider->update($attributes);

            $provider->categories()->sync($this->categoryTermsPayload(
                $validated['category_ids'] ?? [],
                $validated['category_credit_days'] ?? [],
                (int) ($validated['credit_days'] ?? 15)
            ));

            if ($request->has('on_invoice_discount_ids') || $request->has('further_discount_ids')) {
                $this->syncSupplierDiscounts(
                    (int) $provider->id,
                    is_array($request->input('on_invoice_discount_ids')) ? $request->input('on_invoice_discount_ids') : [],
                    is_array($request->input('further_discount_ids')) ? $request->input('further_discount_ids') : []
                );
            }
        });

        return response()->json(['success' => true]);

    }

    private function categoryTermsPayload(array $categoryIds, array $categoryDays, int $defaultDays): array
    {
        $payload = [];
        foreach ($categoryIds as $categoryId) {
            $payload[(int) $categoryId] = [
                'credit_days' => (int) ($categoryDays[$categoryId] ?? $defaultDays),
            ];
        }

        return $payload;
    }

    private function syncSupplierDiscounts(int $providerId, array $onInvoiceIds, array $furtherIds): void
    {
        DB::table('supplier_category_discounts')->where('provider_id', $providerId)->delete();

        $validDiscountIds = \App\Models\PurchaseDiscount::whereNull('deleted_at')
            ->pluck('id')
            ->map(fn ($id) => (int) $id)
            ->flip()
            ->all();

        $onInvoiceClean = array_values(array_unique(array_map('intval', $onInvoiceIds)));
        $furtherClean = array_values(array_diff(
            array_unique(array_map('intval', $furtherIds)),
            $onInvoiceClean
        ));

        $now = now();
        $rows = [];
        $buckets = [
            'on_invoice' => $onInvoiceClean,
            'further_discount' => $furtherClean,
        ];

        foreach ($buckets as $type => $ids) {
            foreach ($ids as $discId) {
                if (! isset($validDiscountIds[$discId])) {
                    continue;
                }
                $rows[] = [
                    'provider_id' => $providerId,
                    'category_id' => 0,
                    'purchase_discount_id' => $discId,
                    'discount_type' => $type,
                    'created_at' => $now,
                    'updated_at' => $now,
                ];
            }
        }

        if (! empty($rows)) {
            DB::table('supplier_category_discounts')->insert($rows);
        }
    }

    private function loadSupplierDiscounts(int $providerId): array
    {
        $rows = DB::table('supplier_category_discounts')
            ->where('provider_id', $providerId)
            ->get(['purchase_discount_id', 'discount_type']);

        $onInvoice = [];
        $further = [];
        foreach ($rows as $row) {
            if ($row->discount_type === 'on_invoice') {
                $onInvoice[] = (int) $row->purchase_discount_id;
            } elseif ($row->discount_type === 'further_discount') {
                $further[] = (int) $row->purchase_discount_id;
            }
        }

        return [
            'on_invoice' => array_values(array_unique($onInvoice)),
            'further_discount' => array_values(array_unique($further)),
        ];
    }

    // ----------- Remdeleteove Provider-------\\

    public function destroy(Request $request, $id)
    {
        $this->authorizeForUser($request->user('api'), 'delete', Provider::class);

        Provider::whereId($id)->update([
            'deleted_at' => Carbon::now(),
        ]);

        return response()->json(['success' => true]);

    }

    // -------------- Delete by selection  ---------------\\

    public function delete_by_selection(Request $request)
    {

        $this->authorizeForUser($request->user('api'), 'delete', Provider::class);

        $selectedIds = $request->selectedIds;
        foreach ($selectedIds as $Provider_id) {
            Provider::whereId($Provider_id)->update([
                'deleted_at' => Carbon::now(),
            ]);
        }

        return response()->json(['success' => true]);
    }

    // ----------- get Number Order Of Suppliers-------\\

    public function getNumberOrder()
    {

        $last = DB::table('providers')->latest('id')->first();

        if ($last) {
            $code = $last->code + 1;
        } else {
            $code = 1;
        }

        return $code;
    }

    // ----------- get Ref Order Of Supplier Opening Balance Payments -------\\

    public function getOpeningBalancePaymentNumberOrder()
    {
        $last = DB::table('provider_opening_balance_payments')->latest('id')->first();

        if ($last) {
            $item = $last->Ref;
            $nwMsg = explode('_', $item);
            $lastPart = end($nwMsg);
            $prefix = implode('_', array_slice($nwMsg, 0, -1));
            $inMsg = (int) $lastPart + 1;
            $code = $prefix . '_' . $inMsg;
        } else {
            $code = 'SUP_OB_PAY_1111';
        }

        return $code;
    }

    public function import(Request $request)
    {
        $this->authorizeForUser($request->user('api'), 'Suppliers_import', Provider::class);

        // 1) File-level validation
        $v = Validator::make($request->all(), [
            'suppliers' => 'required|file|mimes:xls,xlsx|max:20480', // 20MB
        ]);
        if ($v->fails()) {
            return response()->json([
                'status' => false,
                // intentionally omit "message" to avoid leaking "Validation failed"
                'errors' => $v->errors()->all(),
            ], 422);
        }

        $rows = Excel::toArray([], $request->file('suppliers'));
        $sheet = $rows[0] ?? [];
        if (empty($sheet)) {
            return response()->json([
                'status' => false,
                'errors' => ['No data found in the uploaded file.'],
            ], 422);
        }

        // Header detection
        $first = $sheet[0] ?? [];
        $assocInput = is_array($first) && count(array_filter(array_keys($first), 'is_string')) > 0;

        $normalized = [];
        if ($assocInput) {
            foreach ($sheet as $r) {
                $normalized[] = $this->normalizeAssocRowSupplier($r);
            }
            $lineBase = 1; // header already applied in source
        } else {
            $header = array_map(function ($h) {
                return $this->normalizeKeySupplier((string) $h);
            }, $first);
            for ($i = 1; $i < count($sheet); $i++) {
                $row = $sheet[$i];
                $assoc = [];
                foreach ($header as $idx => $key) {
                    $assoc[$key] = $row[$idx] ?? null;
                }
                $normalized[] = $this->normalizeAssocRowSupplier($assoc);
            }
            $lineBase = 2; // data start line if first row was header labels
        }

        $errors = [];
        $prepared = [];
        $codesInFile = [];

        $lastProvider = DB::table('providers')->latest('id')->first();
        $nextGenerated = $lastProvider ? ($lastProvider->code + 1) : 1;

        foreach ($normalized as $i => $row) {
            $line = $i + $lineBase;

            $name = isset($row['name']) ? trim((string) $row['name']) : '';
            $codeRaw = array_key_exists('code', $row) ? $row['code'] : null;
            $email = isset($row['email']) ? trim((string) $row['email']) : '';
            $phone = isset($row['phone']) ? trim((string) $row['phone']) : '';
            $country = isset($row['country']) ? trim((string) $row['country']) : '';
            $city = isset($row['city']) ? trim((string) $row['city']) : '';
            $adresse = isset($row['adresse']) ? trim((string) $row['adresse']) : '';
            $tax_number = isset($row['tax_number']) ? trim((string) $row['tax_number']) : '';
            $account_title = isset($row['account_title']) ? trim((string) $row['account_title']) : null;
            $opening_balance = isset($row['opening_balance']) && is_numeric($row['opening_balance']) ? (float) $row['opening_balance'] : 0;
            $credit_limit = isset($row['credit_limit']) && is_numeric($row['credit_limit']) ? (float) $row['credit_limit'] : 0;

            if ($name === '') {
                $errors[] = "Row {$line}: name is required.";
            }

            // code: if missing, auto-generate sequential integer code
            $code = null;
            if ($codeRaw === null || $codeRaw === '') {
                $code = $nextGenerated++;
            } elseif (is_numeric($codeRaw) && intval($codeRaw) == $codeRaw) {
                $code = intval($codeRaw);
            } else {
                $errors[] = "Row {$line}: code '{$codeRaw}' is not a valid integer.";
            }

            if ($email !== '' && ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
                $errors[] = "Row {$line}: email '{$email}' is not valid.";
            }

            // in-file duplicate codes
            if ($code !== null) {
                if (isset($codesInFile[$code])) {
                    $errors[] = "Row {$line}: duplicate code '{$code}' found in the file (also on row {$codesInFile[$code]}).";
                } else {
                    $codesInFile[$code] = $line;
                }
            }

            $prepared[] = [
                'name' => $name,
                'code' => $code,
                'account_title' => $account_title,
                'email' => $email ?: null,
                'phone' => $phone ?: null,
                'country' => $country ?: null,
                'city' => $city ?: null,
                'adresse' => $adresse ?: null,
                'tax_number' => $tax_number ?: null,
                'opening_balance' => $opening_balance,
                'credit_limit' => $credit_limit,
            ];
        }

        // DB duplicate codes
        $codes = array_values(array_filter(array_map(function ($r) {
            return $r['code'];
        }, $prepared), function ($v) {
            return $v !== null;
        }));
        if (! empty($codes)) {
            $dupes = Provider::whereNull('deleted_at')->whereIn('code', $codes)->pluck('code')->all();
            foreach ($dupes as $dup) {
                $errors[] = "code '{$dup}' already exists in the system.";
            }
        }

        if (! empty($errors)) {
            return response()->json([
                'status' => false,
                'errors' => $errors, // ONLY errors[]
            ], 422);
        }

        // Insert suppliers
        $now = now();
        $insertRows = [];
        foreach ($prepared as $r) {
            $insertRows[] = [
                'name' => $r['name'],
                'code' => $r['code'],
                'account_title' => $r['account_title'] ?? null,
                'email' => $r['email'],
                'phone' => $r['phone'],
                'country' => $r['country'],
                'city' => $r['city'],
                'adresse' => $r['adresse'],
                'tax_number' => $r['tax_number'],
                'opening_balance' => $r['opening_balance'],
                'credit_limit' => $r['credit_limit'],
                'created_at' => $now,
                'updated_at' => $now,
            ];
        }

        DB::transaction(function () use ($insertRows) {
            foreach (array_chunk($insertRows, 1000) as $chunk) {
                Provider::insert($chunk);
            }
        });

        return response()->json([
            'status' => true,
            'imported' => count($insertRows),
            // optionally: 'warnings' => [...]
        ]);
    }

    // --- helpers (private methods in the same controller) ---
    private function normalizeAssocRowSupplier(array $row): array
    {
        $out = [];
        foreach ($row as $k => $v) {
            $key = $this->normalizeKeySupplier((string) $k);
            $out[$this->resolveSupplierSynonym($key)] = $v;
        }

        return $out;
    }

    private function normalizeKeySupplier(string $key): string
    {
        $key = trim(mb_strtolower($key));

        return preg_replace('/[.\s\-]+/u', '_', $key);
    }

    private function resolveSupplierSynonym(string $key): string
    {
        $map = [
            'supplier' => 'name',
            'vendor' => 'name',
            'supplier_name' => 'name',
            'vendor_name' => 'name',

            'supplier_code' => 'code',
            'vendor_code' => 'code',

            'address' => 'adresse',
            'addr' => 'adresse',

            'tax' => 'tax_number',
            'taxno' => 'tax_number',
            'tax_no' => 'tax_number',
            'vat' => 'tax_number',

            'openingbalance' => 'opening_balance',
            'opening_bal' => 'opening_balance',
            'opening_balances' => 'opening_balance',
            'previous_due' => 'opening_balance',
            'previous_dues' => 'opening_balance',

            'creditlimit' => 'credit_limit',
            'credit' => 'credit_limit',
        ];

        return isset($map[$key]) ? $map[$key] : $key;
    }

    // ------------- pay_supplier_due -------------\\

    public function pay_supplier_due(Request $request)
    {
        $this->authorizeForUser($request->user('api'), 'pay_supplier_due', Provider::class);

        if ($request['amount'] > 0) {
            $provider = Provider::findOrFail($request->provider_id);
            $paid_amount_total = $request->amount;

            // Pay opening balance first (only when this supplier has one).
            // Suppliers created before this feature have opening_balance = 0,
            // so this block is skipped and the original purchase-payment flow runs unchanged.
            if ($provider->opening_balance > 0 && $paid_amount_total > 0) {
                if ($paid_amount_total >= $provider->opening_balance) {
                    $opening_balance_paid = $provider->opening_balance;
                    $paid_amount_total -= $provider->opening_balance;
                    $provider->opening_balance = 0;
                } else {
                    $opening_balance_paid = $paid_amount_total;
                    $provider->opening_balance -= $paid_amount_total;
                    $paid_amount_total = 0;
                }
                $provider->save();

                $payment_opening_balance = new ProviderPaymentOpeningBalance;
                $payment_opening_balance->provider_id = $request->provider_id;
                $payment_opening_balance->account_id = $request['account_id'] ? $request['account_id'] : null;
                $payment_opening_balance->Ref = $this->getOpeningBalancePaymentNumberOrder();
                $payment_opening_balance->date = Carbon::now();
                $payment_opening_balance->payment_method_id = $request['payment_method_id'];
                $payment_opening_balance->montant = $opening_balance_paid;
                $payment_opening_balance->change = 0;
                $payment_opening_balance->notes = $request['notes'];
                $payment_opening_balance->user_id = Auth::user()->id;
                $payment_opening_balance->save();

                $account = Account::where('id', $request['account_id'])->exists();
                if ($account) {
                    $account = Account::find($request['account_id']);
                    $account->update([
                        'balance' => $account->balance - $opening_balance_paid,
                    ]);
                }
            }

            $provider_purchases_due = Purchase::where('deleted_at', '=', null)
                ->where('statut', 'received')
                ->where([
                    ['payment_statut', '!=', 'paid'],
                    ['provider_id', $request->provider_id],
                ])->get();

            foreach ($provider_purchases_due as $key => $provider_purchase) {
                if ($paid_amount_total == 0) {
                    break;
                }
                $due = $provider_purchase->GrandTotal - $provider_purchase->paid_amount;

                if ($paid_amount_total >= $due) {
                    $amount = $due;
                    $payment_status = 'paid';
                } else {
                    $amount = $paid_amount_total;
                    $payment_status = 'partial';
                }

                $payment_purchase = new PaymentPurchase;
                $payment_purchase->purchase_id = $provider_purchase->id;
                $payment_purchase->account_id = $request['account_id'] ? $request['account_id'] : null;
                $payment_purchase->Ref = app('App\Http\Controllers\PaymentPurchasesController')->getNumberOrder();
                $payment_purchase->date = Carbon::now();
                $payment_purchase->payment_method_id = $request['payment_method_id'];
                $payment_purchase->montant = $amount;
                $payment_purchase->change = 0;
                $payment_purchase->notes = $request['notes'];
                $payment_purchase->user_id = Auth::user()->id;
                $payment_purchase->save();

                $account = Account::where('id', $request['account_id'])->exists();

                if ($account) {
                    // Account exists, perform the update
                    $account = Account::find($request['account_id']);
                    $account->update([
                        'balance' => $account->balance - $amount,
                    ]);
                }

                $provider_purchase->paid_amount += $amount;
                $provider_purchase->payment_statut = $payment_status;
                $provider_purchase->save();

                $paid_amount_total -= $amount;
            }
        }

        return response()->json(['success' => true]);

    }

    // ------------- pay_purchase_return_due -------------\\

    public function pay_purchase_return_due(Request $request)
    {
        $this->authorizeForUser($request->user('api'), 'pay_purchase_return_due', Provider::class);

        if ($request['amount'] > 0) {
            $supplier_purchase_return_due = PurchaseReturn::where('deleted_at', '=', null)
                ->where([
                    ['payment_statut', '!=', 'paid'],
                    ['provider_id', $request->provider_id],
                ])->get();

            $paid_amount_total = $request->amount;

            foreach ($supplier_purchase_return_due as $key => $supplier_purchase_return) {
                if ($paid_amount_total == 0) {
                    break;
                }
                $due = $supplier_purchase_return->GrandTotal - $supplier_purchase_return->paid_amount;

                if ($paid_amount_total >= $due) {
                    $amount = $due;
                    $payment_status = 'paid';
                } else {
                    $amount = $paid_amount_total;
                    $payment_status = 'partial';
                }

                $payment_purchase_return = new PaymentPurchaseReturns;
                $payment_purchase_return->purchase_return_id = $supplier_purchase_return->id;
                $payment_purchase_return->account_id = $request['account_id'] ? $request['account_id'] : null;
                $payment_purchase_return->Ref = app('App\Http\Controllers\PaymentPurchaseReturnsController')->getNumberOrder();
                $payment_purchase_return->date = Carbon::now();
                $payment_purchase_return->payment_method_id = $request['payment_method_id'];
                $payment_purchase_return->montant = $amount;
                $payment_purchase_return->change = 0;
                $payment_purchase_return->notes = $request['notes'];
                $payment_purchase_return->user_id = Auth::user()->id;
                $payment_purchase_return->save();

                $account = Account::where('id', $request['account_id'])->exists();

                if ($account) {
                    // Account exists, perform the update
                    $account = Account::find($request['account_id']);
                    $account->update([
                        'balance' => $account->balance + $amount,
                    ]);
                }

                $supplier_purchase_return->paid_amount += $amount;
                $supplier_purchase_return->payment_statut = $payment_status;
                $supplier_purchase_return->save();

                $paid_amount_total -= $amount;
            }
        }

        return response()->json(['success' => true]);

    }
}
