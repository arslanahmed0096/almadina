<?php

namespace App\Http\Controllers;

use App\Models\Account;
use App\Models\PaymentMethod;
use App\Models\PaymentPurchase;
use App\Models\Provider;
use App\Models\ProviderPaymentOpeningBalance;
use App\Models\Purchase;
use App\Models\SupplierPayment;
use App\Models\UserWarehouse;
use App\Services\PaymentAccountService;
use App\Services\SupplierPaymentAllocationService;
use App\Services\SupplierCreditTermsService;
use Carbon\Carbon;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class SupplierPaymentController extends BaseController
{
    public function index(Request $request)
    {
        $this->authorizeForUser($request->user('api'), 'view', PaymentPurchase::class);

        $query = SupplierPayment::with(['provider:id,name', 'paymentMethod:id,name', 'account:id,account_name,account_num', 'user:id,username'])
            ->with(['allocations' => fn ($q) => $q->with('purchase:id,Ref,date,GrandTotal')->whereNull('deleted_at')->orderBy('purchase_id')])
            ->with('openingBalanceAllocation')
            ->orderByDesc('payment_date')->orderByDesc('id');

        if ($request->filled('provider_id')) {
            $query->where('provider_id', $request->integer('provider_id'));
        }

        return response()->json([
            'payments' => $query->paginate((int) $request->input('limit', 20)),
            'providers' => Provider::whereNull('deleted_at')->orderBy('name')->get(['id', 'name']),
            'payment_methods' => PaymentMethod::whereNull('deleted_at')->orderBy('name')->get(['id', 'name']),
            'accounts' => Account::whereNull('deleted_at')->orderBy('account_name')->get(['id', 'account_name', 'account_num', 'account_type', 'balance']),
        ]);
    }

    public function listing(Request $request)
    {
        $this->authorizeForUser($request->user('api'), 'view', PaymentPurchase::class);

        $tz = config('app.timezone', 'Asia/Karachi');
        $today = Carbon::today($tz);
        $todayStr = $today->toDateString();
        $monthStartStr = $today->copy()->startOfMonth()->toDateString();
        $monthEndStr = $today->copy()->endOfMonth()->toDateString();

        $providerId = $request->filled('provider_id') ? (int) $request->input('provider_id') : null;
        $methodId = $request->filled('payment_method_id') ? (int) $request->input('payment_method_id') : null;
        $fromDate = $request->filled('from_date') ? (string) $request->input('from_date') : null;
        $toDate = $request->filled('to_date') ? (string) $request->input('to_date') : null;
        $search = trim((string) $request->input('search', ''));
        $perPage = min(100, max(10, (int) $request->input('per_page', 10)));
        $page = max(1, (int) $request->input('page', 1));

        // Precompute current remaining due & next due date per supplier (matching Supplier Aging / Recovery Desk)
        $effDueExpr = "COALESCE(DATE(payment_due_date), DATE_ADD(DATE(date), INTERVAL COALESCE(payment_due_days, 15) DAY))";
        $purchaseDueByProvider = DB::table('purchases')
            ->whereNull('deleted_at')
            ->where('statut', 'received')
            ->whereRaw('(GrandTotal - paid_amount) > 0.009')
            ->selectRaw("
                provider_id,
                COALESCE(SUM(GREATEST(0, GrandTotal - paid_amount)), 0) as bills_due,
                MIN({$effDueExpr}) as next_due_date,
                MIN(CASE WHEN {$effDueExpr} >= ? THEN {$effDueExpr} END) as next_upcoming_due_date,
                COALESCE(SUM(CASE WHEN {$effDueExpr} < ? THEN GREATEST(0, GrandTotal - paid_amount) ELSE 0 END), 0) as overdue_amount
            ", [$todayStr, $todayStr])
            ->groupBy('provider_id')
            ->get()
            ->keyBy('provider_id');

        $providersMap = DB::table('providers')
            ->whereNull('deleted_at')
            ->get(['id', 'name', 'phone', 'city', 'opening_balance'])
            ->keyBy('id');

        $supplierBalanceInfo = function (int $pid) use ($providersMap, $purchaseDueByProvider, $todayStr): array {
            $prov = $providersMap->get($pid);
            $pRow = $purchaseDueByProvider->get($pid);
            $ob = round(max(0, (float) ($prov->opening_balance ?? 0)), 2);
            $billsDue = round((float) ($pRow->bills_due ?? 0), 2);
            $remainingDue = round($ob + $billsDue, 2);
            $nextDue = $pRow->next_due_date ?? null;
            $upcomingDue = $pRow->next_upcoming_due_date ?? null;
            $overdueAmt = round((float) ($pRow->overdue_amount ?? 0), 2);

            return [
                'provider_name' => (string) ($prov->name ?? 'Unknown Supplier'),
                'provider_phone' => (string) ($prov->phone ?? ''),
                'provider_city' => (string) ($prov->city ?? ''),
                'remaining_due' => $remainingDue,
                'bills_due' => $billsDue,
                'opening_balance' => $ob,
                'overdue_amount' => $overdueAmt,
                'next_due_date' => $nextDue,
                'next_upcoming_due_date' => $upcomingDue,
                'is_overdue' => $nextDue !== null && $nextDue < $todayStr,
            ];
        };

        $records = [];

        // 1. Multi-invoice / opening-balance Supplier Payments
        $spQuery = SupplierPayment::with([
            'paymentMethod:id,name',
            'account:id,account_name,account_num',
            'user:id,username',
            'allocations' => fn ($q) => $q->with('purchase:id,Ref')->whereNull('deleted_at'),
        ])->where(function ($q) {
            $q->whereNull('status')->orWhere('status', '!=', 'cancelled');
        });

        if ($providerId) {
            $spQuery->where('provider_id', $providerId);
        }
        if ($methodId) {
            $spQuery->where('payment_method_id', $methodId);
        }
        if ($fromDate) {
            $spQuery->whereDate('payment_date', '>=', $fromDate);
        }
        if ($toDate) {
            $spQuery->whereDate('payment_date', '<=', $toDate);
        }

        foreach ($spQuery->get() as $sp) {
            $pid = (int) $sp->provider_id;
            $bal = $supplierBalanceInfo($pid);
            $allocRefs = $sp->allocations
                ->map(fn ($a) => optional($a->purchase)->Ref)
                ->filter()
                ->values()
                ->all();
            if ((float) ($sp->opening_balance_amount ?? 0) > 0) {
                array_unshift($allocRefs, 'Opening Balance');
            }

            $sourceDetails = [];
            if ($sp->account) {
                $sourceDetails[] = trim($sp->account->account_name . ($sp->account->account_num ? ' (' . $sp->account->account_num . ')' : ''));
            }
            if (! empty($sp->bank_name)) {
                $sourceDetails[] = 'Bank: ' . $sp->bank_name;
            }
            if (! empty($sp->cheque_number)) {
                $sourceDetails[] = 'Cheque #' . $sp->cheque_number . ($sp->cheque_status ? ' (' . $sp->cheque_status . ')' : '');
            }
            if (! empty($sp->transaction_reference)) {
                $sourceDetails[] = 'Txn: ' . $sp->transaction_reference;
            }

            $dateStr = $sp->payment_date ? Carbon::parse($sp->payment_date)->toDateString() : '';

            $records[] = [
                'key' => 'sp-' . $sp->id,
                'source_type' => 'supplier_payment',
                'payment_date' => $dateStr,
                'sort_ts' => $dateStr ? Carbon::parse($dateStr)->timestamp : 0,
                'sort_id' => (int) $sp->id,
                'reference' => (string) ($sp->reference ?: ('SP-' . $sp->id)),
                'provider_id' => $pid,
                'provider_name' => $bal['provider_name'],
                'provider_phone' => $bal['provider_phone'],
                'provider_city' => $bal['provider_city'],
                'amount' => round((float) $sp->amount, 2),
                'payment_method_id' => (int) ($sp->payment_method_id ?? 0),
                'payment_method' => (string) (optional($sp->paymentMethod)->name ?: 'Cash'),
                'source_details' => implode(' · ', $sourceDetails),
                'allocated_refs' => $allocRefs,
                'remaining_due' => $bal['remaining_due'],
                'bills_due' => $bal['bills_due'],
                'opening_balance' => $bal['opening_balance'],
                'overdue_amount' => $bal['overdue_amount'],
                'next_due_date' => $bal['next_due_date'],
                'next_upcoming_due_date' => $bal['next_upcoming_due_date'],
                'is_overdue' => $bal['is_overdue'],
                'recorded_by' => (string) (optional($sp->user)->username ?: 'System'),
                'notes' => (string) ($sp->notes ?? ''),
            ];
        }

        // 2. Standalone Purchase Payments (not linked to a supplier_payment_id)
        $ppQuery = PaymentPurchase::with([
            'purchase:id,Ref,provider_id',
            'payment_method:id,name',
            'account:id,account_name,account_num',
            'user:id,username',
        ])
            ->whereNull('deleted_at')
            ->whereNull('supplier_payment_id')
            ->whereHas('purchase', fn ($q) => $q->whereNull('deleted_at'));

        if ($providerId) {
            $ppQuery->whereHas('purchase', fn ($q) => $q->where('provider_id', $providerId));
        }
        if ($methodId) {
            $ppQuery->where('payment_method_id', $methodId);
        }
        if ($fromDate) {
            $ppQuery->whereDate('date', '>=', $fromDate);
        }
        if ($toDate) {
            $ppQuery->whereDate('date', '<=', $toDate);
        }

        foreach ($ppQuery->get() as $pp) {
            if (! $pp->purchase) {
                continue;
            }
            $pid = (int) $pp->purchase->provider_id;
            $bal = $supplierBalanceInfo($pid);
            $sourceDetails = [];
            if ($pp->account) {
                $sourceDetails[] = trim($pp->account->account_name . ($pp->account->account_num ? ' (' . $pp->account->account_num . ')' : ''));
            }
            $dateStr = $pp->date ? Carbon::parse($pp->date)->toDateString() : '';

            $records[] = [
                'key' => 'pp-' . $pp->id,
                'source_type' => 'purchase_payment',
                'payment_date' => $dateStr,
                'sort_ts' => $dateStr ? Carbon::parse($dateStr)->timestamp : 0,
                'sort_id' => (int) $pp->id,
                'reference' => (string) ($pp->Ref ?: ('PP-' . $pp->id)),
                'provider_id' => $pid,
                'provider_name' => $bal['provider_name'],
                'provider_phone' => $bal['provider_phone'],
                'provider_city' => $bal['provider_city'],
                'amount' => round((float) $pp->montant, 2),
                'payment_method_id' => (int) ($pp->payment_method_id ?? 0),
                'payment_method' => (string) (optional($pp->payment_method)->name ?: 'Cash'),
                'source_details' => implode(' · ', $sourceDetails),
                'allocated_refs' => array_filter([(string) ($pp->purchase->Ref ?? '')]),
                'remaining_due' => $bal['remaining_due'],
                'bills_due' => $bal['bills_due'],
                'opening_balance' => $bal['opening_balance'],
                'overdue_amount' => $bal['overdue_amount'],
                'next_due_date' => $bal['next_due_date'],
                'next_upcoming_due_date' => $bal['next_upcoming_due_date'],
                'is_overdue' => $bal['is_overdue'],
                'recorded_by' => (string) (optional($pp->user)->username ?: 'System'),
                'notes' => (string) ($pp->notes ?? ''),
            ];
        }

        // Apply free-text search across supplier, ref, payment source, allocated bills, notes
        if ($search !== '') {
            $needle = mb_strtolower($search);
            $records = array_values(array_filter($records, function ($r) use ($needle) {
                $hay = mb_strtolower(
                    $r['provider_name'] . ' ' .
                    $r['provider_phone'] . ' ' .
                    $r['reference'] . ' ' .
                    $r['payment_method'] . ' ' .
                    $r['source_details'] . ' ' .
                    implode(' ', $r['allocated_refs']) . ' ' .
                    $r['notes'] . ' ' .
                    $r['recorded_by']
                );
                return str_contains($hay, $needle);
            }));
        }

        usort($records, fn ($a, $b) => [$b['sort_ts'], $b['sort_id']] <=> [$a['sort_ts'], $a['sort_id']]);

        $totalPaidFiltered = round(array_sum(array_column($records, 'amount')), 2);
        $paidToday = 0.0;
        $paidThisMonth = 0.0;
        $uniqueSuppliersDue = [];
        foreach ($records as $r) {
            if ($r['payment_date'] === $todayStr) {
                $paidToday += $r['amount'];
            }
            if ($r['payment_date'] >= $monthStartStr && $r['payment_date'] <= $monthEndStr) {
                $paidThisMonth += $r['amount'];
            }
            if (! isset($uniqueSuppliersDue[$r['provider_id']])) {
                $uniqueSuppliersDue[$r['provider_id']] = $r['remaining_due'];
            }
        }

        $totalRows = count($records);
        $lastPage = max(1, (int) ceil($totalRows / $perPage));
        $page = min($page, $lastPage);
        $pagedItems = array_slice($records, ($page - 1) * $perPage, $perPage);

        return response()->json([
            'kpis' => [
                'total_paid_filtered' => $totalPaidFiltered,
                'payments_count' => $totalRows,
                'suppliers_paid_count' => count($uniqueSuppliersDue),
                'total_remaining_due' => round(array_sum($uniqueSuppliersDue), 2),
                'paid_today' => round($paidToday, 2),
                'paid_this_month' => round($paidThisMonth, 2),
            ],
            'items' => $pagedItems,
            'meta' => [
                'current_page' => $page,
                'last_page' => $lastPage,
                'per_page' => $perPage,
                'total' => $totalRows,
            ],
            'providers' => Provider::whereNull('deleted_at')->orderBy('name')->get(['id', 'name']),
            'payment_methods' => PaymentMethod::whereNull('deleted_at')->orderBy('name')->get(['id', 'name']),
        ]);
    }

    public function outstanding(Request $request)
    {
        $this->authorizeForUser($request->user('api'), 'view', PaymentPurchase::class);
        $data = $request->validate(['provider_id' => ['required', 'integer', 'exists:providers,id']]);
        $provider = Provider::whereNull('deleted_at')->findOrFail((int) $data['provider_id']);
        $purchases = $this->outstandingQuery($request, (int) $data['provider_id'])->get();
        $creditTerms = app(SupplierCreditTermsService::class);
        $purchaseBalance = 0;
        $overdueBalance = 0;
        $invoices = $purchases->map(function ($purchase) use ($creditTerms, &$purchaseBalance, &$overdueBalance) {
            $outstanding = round(max(0, (float) $purchase->GrandTotal - (float) $purchase->paid_amount), 2);
            $purchaseBalance += $outstanding;
            foreach ($creditTerms->outstanding($purchase, Carbon::today()) as $term) {
                if (Carbon::parse($term['due_date'])->lt(Carbon::today())) {
                    $overdueBalance += $term['outstanding'];
                }
            }

            return [
                'id' => $purchase->id,
                'reference' => $purchase->Ref,
                'date' => $purchase->date,
                'grand_total' => (float) $purchase->GrandTotal,
                'paid_amount' => (float) $purchase->paid_amount,
                'outstanding' => $outstanding,
                'warehouse' => optional($purchase->warehouse)->name,
            ];
        })->values();
        $openingBalance = round(max(0, (float) $provider->opening_balance), 2);

        return response()->json([
            'invoices' => $invoices,
            'opening_balance' => $openingBalance,
            'purchase_credit_balance' => round($purchaseBalance, 2),
            'overdue_balance' => round($overdueBalance, 2),
            'total_outstanding' => round($openingBalance + $purchaseBalance, 2),
        ]);
    }

    public function store(Request $request, PaymentAccountService $accountService, SupplierPaymentAllocationService $allocationService)
    {
        $this->authorizeForUser($request->user('api'), 'create', PaymentPurchase::class);
        $data = $request->validate([
            'provider_id' => ['required', 'integer', 'exists:providers,id'],
            'payment_date' => ['required', 'date_format:Y-m-d'],
            'amount' => ['required', 'numeric', 'gt:0'],
            'payment_method_id' => ['required', 'integer', 'exists:payment_methods,id'],
            'account_id' => ['nullable', 'integer', 'exists:accounts,id'],
            'bank_name' => ['nullable', 'string', 'max:191'],
            'bank_account_number' => ['nullable', 'string', 'max:191'],
            'transaction_reference' => ['nullable', 'string', 'max:191'],
            'transfer_date' => ['nullable', 'date_format:Y-m-d'],
            'cheque_number' => ['nullable', 'string', 'max:191'],
            'cheque_date' => ['nullable', 'date_format:Y-m-d'],
            'cheque_status' => ['nullable', 'in:pending,cleared,bounced,cancelled'],
            'clearance_date' => ['nullable', 'date_format:Y-m-d'],
            'notes' => ['nullable', 'string'],
        ]);

        $method = PaymentMethod::findOrFail($data['payment_method_id']);
        $methodName = strtolower((string) $method->name);
        $isCheque = str_contains($methodName, 'cheque') || str_contains($methodName, 'check');
        $isBank = str_contains($methodName, 'bank') || $isCheque;
        if ($isCheque && (empty($data['cheque_number']) || empty($data['cheque_date']))) {
            throw ValidationException::withMessages(['cheque_number' => ['Cheque number and cheque date are required.']]);
        }
        if ($isBank && empty($data['bank_account_number']) && empty($data['account_id'])) {
            throw ValidationException::withMessages(['bank_account_number' => ['Select a bank account or enter the bank account number.']]);
        }
        $account = $accountService->resolve($method, $data['account_id'] ?? null);

        $payment = DB::transaction(function () use ($request, $data, $method, $account, $allocationService) {
            $provider = Provider::whereNull('deleted_at')->lockForUpdate()->findOrFail($data['provider_id']);
            $invoices = $this->outstandingQuery($request, (int) $data['provider_id'])->lockForUpdate()->get();
            $amount = round((float) $data['amount'], 2);
            $allocation = $allocationService->planCombined($invoices, $amount, (float) $provider->opening_balance);
            $openingBalanceAmount = $allocation['opening_balance_amount'];
            $allocationPlan = $allocation['invoices'];
            if ($openingBalanceAmount > 0) {
                $this->authorizeForUser($request->user('api'), 'pay_supplier_due', Provider::class);
            }

            $payment = SupplierPayment::create(array_merge($data, [
                'reference' => 'SP-'.now()->format('YmdHis').'-'.strtoupper(substr(bin2hex(random_bytes(3)), 0, 6)),
                'user_id' => Auth::id(),
                'account_id' => $account?->id,
                'cheque_status' => $data['cheque_status'] ?? (str_contains(strtolower($method->name), 'cheque') ? 'pending' : null),
                'status' => 'posted',
                'opening_balance_amount' => $openingBalanceAmount,
            ]));

            if ($openingBalanceAmount > 0) {
                $provider->update([
                    'opening_balance' => round((float) $provider->opening_balance - $openingBalanceAmount, 2),
                ]);
                ProviderPaymentOpeningBalance::create([
                    'provider_id' => $provider->id,
                    'supplier_payment_id' => $payment->id,
                    'account_id' => $account?->id,
                    'Ref' => $payment->reference.'-OB',
                    'date' => $data['payment_date'],
                    'payment_method_id' => $method->id,
                    'montant' => $openingBalanceAmount,
                    'change' => 0,
                    'notes' => $data['notes'] ?? null,
                    'user_id' => Auth::id(),
                ]);
            }

            $sequence = 1;
            foreach ($allocationPlan as $allocation) {
                $purchase = $allocation['purchase'];
                $allocated = $allocation['amount'];

                PaymentPurchase::create([
                    'purchase_id' => $purchase->id,
                    'supplier_payment_id' => $payment->id,
                    'account_id' => $account?->id,
                    'Ref' => $payment->reference.'-'.str_pad($sequence++, 2, '0', STR_PAD_LEFT),
                    'date' => $data['payment_date'],
                    'payment_method_id' => $method->id,
                    'montant' => $allocated,
                    'change' => 0,
                    'notes' => $data['notes'] ?? null,
                    'user_id' => Auth::id(),
                ]);

                $newPaid = round((float) $purchase->paid_amount + $allocated, 2);
                $purchase->update([
                    'paid_amount' => $newPaid,
                    'payment_statut' => $newPaid >= round((float) $purchase->GrandTotal, 2) ? 'paid' : 'partial',
                ]);
            }

            if ($account) {
                $lockedAccount = Account::lockForUpdate()->findOrFail($account->id);
                $lockedAccount->update(['balance' => round((float) $lockedAccount->balance - $amount, 2)]);
            }

            return $payment->load(['provider', 'paymentMethod', 'account', 'allocations.purchase', 'openingBalanceAllocation']);
        }, 5);

        return response()->json(['success' => true, 'payment' => $payment], 201);
    }

    public function destroy(Request $request, SupplierPayment $supplierPayment)
    {
        $this->authorizeForUser($request->user('api'), 'delete', PaymentPurchase::class);
        if ($supplierPayment->status === 'cancelled') {
            return response()->json(['success' => true]);
        }

        DB::transaction(function () use ($supplierPayment) {
            $payment = SupplierPayment::lockForUpdate()->findOrFail($supplierPayment->id);
            $allocations = PaymentPurchase::where('supplier_payment_id', $payment->id)->whereNull('deleted_at')->lockForUpdate()->get();
            foreach ($allocations as $allocation) {
                $purchase = Purchase::lockForUpdate()->findOrFail($allocation->purchase_id);
                $newPaid = round(max(0, (float) $purchase->paid_amount - (float) $allocation->montant), 2);
                $purchase->update([
                    'paid_amount' => $newPaid,
                    'payment_statut' => $newPaid <= 0 ? 'unpaid' : ($newPaid >= (float) $purchase->GrandTotal ? 'paid' : 'partial'),
                ]);
                // Use an explicit update so the existing Accounting V2 observer
                // posts the payment-purchase reversal journal.
                $allocation->update(['deleted_at' => now()]);
            }
            if ((float) $payment->opening_balance_amount > 0) {
                $provider = Provider::lockForUpdate()->findOrFail($payment->provider_id);
                $provider->update([
                    'opening_balance' => round((float) $provider->opening_balance + (float) $payment->opening_balance_amount, 2),
                ]);
                $openingAllocation = ProviderPaymentOpeningBalance::where('supplier_payment_id', $payment->id)
                    ->whereNull('deleted_at')
                    ->lockForUpdate()
                    ->first();
                if ($openingAllocation) {
                    $openingAllocation->delete();
                }
            }
            if ($payment->account_id) {
                $account = Account::lockForUpdate()->findOrFail($payment->account_id);
                $account->update(['balance' => round((float) $account->balance + (float) $payment->amount, 2)]);
            }
            $payment->update(['status' => 'cancelled', 'cancelled_at' => now()]);
        }, 5);

        return response()->json(['success' => true]);
    }

    private function outstandingQuery(Request $request, int $providerId)
    {
        $query = Purchase::with(['warehouse:id,name', 'categoryCreditTerms'])
            ->where('provider_id', $providerId)
            ->whereNull('deleted_at')
            ->where('statut', 'received')
            ->whereRaw('GrandTotal > paid_amount')
            ->orderBy('date')->orderBy('id');

        $user = $request->user('api');
        if (! $user->is_all_warehouses) {
            $query->whereIn('warehouse_id', UserWarehouse::where('user_id', $user->id)->pluck('warehouse_id'));
        }
        return $query;
    }
}
