<?php

namespace App\Console\Commands;

use App\Models\Purchase;
use App\Services\Procurement\ProcurementNotificationService;
use Carbon\Carbon;
use Illuminate\Console\Command;

class NotifyPurchasePaymentDue extends Command
{
    protected $signature = 'purchases:notify-payment-due';

    protected $description = 'Notify Super Admin and authorized roles about supplier invoices due in 2 days, due today, or overdue';

    public function handle(ProcurementNotificationService $notifications): int
    {
        $today = Carbon::today(config('app.timezone'));
        $todayStr = $today->toDateString();
        $inTwoDaysStr = $today->copy()->addDays(2)->toDateString();
        $processed = 0;

        Purchase::query()
            ->with('provider:id,name')
            ->whereNull('deleted_at')
            ->where('statut', 'received')
            ->whereNotNull('payment_due_date')
            ->where(function ($query) use ($todayStr, $inTwoDaysStr) {
                $query->whereDate('payment_due_date', '=', $inTwoDaysStr)
                    ->orWhereDate('payment_due_date', '<=', $todayStr);
            })
            ->whereRaw('(GrandTotal - paid_amount) > 0.009')
            ->orderBy('id')
            ->chunkById(100, function ($purchases) use ($today, $notifications, &$processed) {
                foreach ($purchases as $purchase) {
                    $dueDate = Carbon::parse($purchase->payment_due_date)->startOfDay();
                    $days = (int) $today->diffInDays($dueDate, false);
                    $dueDateStr = $dueDate->toDateString();
                    $providerName = optional($purchase->provider)->name ?: 'supplier';
                    $outstanding = number_format(max(0, (float) $purchase->GrandTotal - (float) $purchase->paid_amount), 2, '.', '');

                    if ($days === 2) {
                        $action = 'purchase_payment_due_in_2_days';
                        $message = "Supplier invoice {$purchase->Ref} for {$providerName} is due in 2 days (Due: {$dueDateStr}). Outstanding amount: PKR {$outstanding}.";
                    } elseif ($days === 0) {
                        $action = 'purchase_payment_due_today';
                        $message = "Supplier invoice {$purchase->Ref} for {$providerName} is due today ({$dueDateStr}). Outstanding amount: PKR {$outstanding}.";
                    } elseif ($days < 0) {
                        $overdueDays = abs($days);
                        $action = 'purchase_payment_overdue';
                        $message = "Supplier invoice {$purchase->Ref} for {$providerName} is overdue by {$overdueDays} day(s) (Due: {$dueDateStr}). Outstanding amount: PKR {$outstanding}.";
                    } else {
                        continue;
                    }

                    $notifications->send(
                        'notify_supplier_payment_due',
                        (int) $purchase->warehouse_id,
                        $action,
                        $message,
                        $purchase->Ref,
                        '/app/purchases/detail/'.$purchase->id
                    );
                    $processed++;
                }
            });

        $this->info("Processed {$processed} supplier invoice due reminder(s).");

        return self::SUCCESS;
    }
}
