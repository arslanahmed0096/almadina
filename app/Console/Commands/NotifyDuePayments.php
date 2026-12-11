<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;

class NotifyDuePayments extends Command
{
    protected $signature = 'payments:notify-due';

    protected $description = 'Run both supplier and customer due-payment notification reminders (2 days before, due today, and overdue)';

    public function handle(): int
    {
        $this->info('Running supplier payment due notifications...');
        $purchaseExit = $this->call('purchases:notify-payment-due');

        $this->info('Running customer sale payment due notifications...');
        $saleExit = $this->call('invoices:send-overdue-credit-reminders');

        return ($purchaseExit === self::SUCCESS && $saleExit === self::SUCCESS)
            ? self::SUCCESS
            : self::FAILURE;
    }
}
