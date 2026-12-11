<?php

namespace App\Console\Commands;

use App\Models\OverdueCreditReminder;
use App\Models\Sale;
use App\Models\User;
use App\Notifications\OverdueCreditInvoiceNotification;
use App\Services\CustomerCreditService;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;

class SendOverdueCreditReminders extends Command
{
    protected $signature = 'invoices:send-overdue-credit-reminders';

    protected $description = 'Send daily role-configured, branch-scoped reminders for customer credit invoices due in 2 days, due today, or overdue';

    public function handle(CustomerCreditService $creditService): int
    {
        $today = Carbon::today(config('app.timezone'));
        $todayStr = $today->toDateString();
        $inTwoDaysStr = $today->copy()->addDays(2)->toDateString();
        $sent = 0;

        Sale::query()
            ->with(['client:id,name', 'warehouse:id,name'])
            ->whereNull('deleted_at')
            ->whereNotNull('credit_due_date')
            ->whereNotIn('statut', ['cancelled', 'canceled', 'voided'])
            ->whereRaw('(GrandTotal - paid_amount) > 0.009')
            ->where(function ($query) use ($todayStr, $inTwoDaysStr) {
                $query->whereDate('credit_due_date', '=', $inTwoDaysStr)
                    ->orWhereDate('credit_due_date', '<=', $todayStr);
            })
            ->orderBy('id')
            ->chunkById(100, function ($sales) use ($creditService, $today, $todayStr, &$sent) {
                foreach ($sales as $sale) {
                    $outstanding = $creditService->outstandingForSale($sale);
                    if ($outstanding <= 0.009) {
                        continue;
                    }

                    $dueDate = Carbon::parse($sale->credit_due_date)->startOfDay();
                    $daysUntilDue = (int) $today->diffInDays($dueDate, false);

                    if ($daysUntilDue === 2) {
                        $stage = 'due_in_2_days';
                    } elseif ($daysUntilDue === 0) {
                        $stage = 'due_today';
                    } elseif ($daysUntilDue < 0) {
                        $stage = 'overdue';
                    } else {
                        continue;
                    }

                    $invoice = [
                        'id' => (int) $sale->id,
                        'invoice_date' => $sale->date ? Carbon::parse($sale->date)->toDateString() : null,
                        'credit_due_date' => $dueDate->toDateString(),
                        'original_amount' => round((float) $sale->GrandTotal, 2),
                        'paid_amount' => round((float) $sale->paid_amount, 2),
                        'outstanding_amount' => round($outstanding, 2),
                        'days_overdue' => $daysUntilDue < 0 ? abs($daysUntilDue) : 0,
                    ];

                    foreach ($this->recipients($sale) as $user) {
                        $history = OverdueCreditReminder::firstOrCreate([
                            'sale_id' => $sale->id,
                            'user_id' => $user->id,
                            'reminder_date' => $todayStr,
                        ]);

                        if (! $history->wasRecentlyCreated) {
                            continue;
                        }

                        $user->notify(new OverdueCreditInvoiceNotification($sale, $invoice, $stage));
                        $sent++;
                    }
                }
            });

        $this->info("Sent {$sent} sale payment due/overdue reminder(s).");

        return self::SUCCESS;
    }

    private function recipients(Sale $sale)
    {
        $users = User::query()
            ->where('statut', 1)
            ->whereNull('deleted_at')
            ->where(function ($query) use ($sale) {
                $query->where('is_all_warehouses', 1)
                    ->orWhereExists(function ($subquery) use ($sale) {
                        $subquery->select(DB::raw(1))
                            ->from('user_warehouse')
                            ->whereColumn('user_warehouse.user_id', 'users.id')
                            ->where('user_warehouse.warehouse_id', $sale->warehouse_id);
                    });
            })
            ->distinct()
            ->get();

        return $users->filter(function (User $user) {
            return $user->isSuperAdmin()
                || $user->effectivePermissionNames()->contains('notify_sale_payment_due');
        })->values();
    }
}
