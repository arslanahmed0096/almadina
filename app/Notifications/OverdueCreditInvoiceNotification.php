<?php

namespace App\Notifications;

use App\Models\Sale;
use Illuminate\Bus\Queueable;
use Illuminate\Notifications\Notification;

class OverdueCreditInvoiceNotification extends Notification
{
    use Queueable;

    public function __construct(
        private Sale $sale,
        private array $invoice,
        private string $reminderStage = 'overdue'
    ) {
    }

    public function via($notifiable): array
    {
        return ['database'];
    }

    public function toArray($notifiable): array
    {
        $customer = optional($this->sale->client)->name ?: 'Customer';
        $amount = number_format((float) ($this->invoice['outstanding_amount'] ?? 0), 2);
        $dueDate = (string) ($this->invoice['credit_due_date'] ?? '');
        $daysOverdue = (int) ($this->invoice['days_overdue'] ?? 0);

        if ($this->reminderStage === 'due_in_2_days') {
            $type = 'credit_invoice_due_in_2_days';
            $title = 'Sale Payment Due in 2 Days';
            $message = "Invoice {$this->sale->Ref} for {$customer} is due in 2 days (Due date: {$dueDate}). Outstanding amount: PKR {$amount}.";
        } elseif ($this->reminderStage === 'due_today') {
            $type = 'credit_invoice_due_today';
            $title = 'Sale Payment Due Today';
            $message = "Invoice {$this->sale->Ref} for {$customer} is due today ({$dueDate}). Outstanding amount: PKR {$amount}.";
        } else {
            $type = 'overdue_credit_invoice';
            $title = 'Overdue Credit Invoice';
            $overdueSuffix = $daysOverdue > 0 ? " by {$daysOverdue} day(s)" : '';
            $message = "Invoice {$this->sale->Ref} for {$customer} is overdue{$overdueSuffix}. Outstanding amount: PKR {$amount}. Due date: {$dueDate}.";
        }

        return [
            'type' => $type,
            'reminder_stage' => $this->reminderStage,
            'title' => $title,
            'sale_id' => (int) $this->sale->id,
            'reference' => (string) $this->sale->Ref,
            'customer_name' => $customer,
            'invoice_date' => $this->invoice['invoice_date'] ?? null,
            'credit_due_date' => $dueDate,
            'original_amount' => $this->invoice['original_amount'] ?? 0,
            'paid_amount' => $this->invoice['paid_amount'] ?? 0,
            'outstanding_amount' => $this->invoice['outstanding_amount'] ?? 0,
            'days_overdue' => $daysOverdue,
            'warehouse_name' => optional($this->sale->warehouse)->name,
            'message' => $message,
            'url' => '/app/sales/detail/'.$this->sale->id,
        ];
    }
}
