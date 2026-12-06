<?php

namespace App\Console\Commands;

use App\Models\Setting;
use App\Services\Billing\BillingAutomation;
use Illuminate\Console\Command;

class AutomateCommand extends Command
{
    protected $signature = 'billing:automate';

    protected $description = 'Make renewal invoices, send reminders and suspend overdue hosting, as the automation settings say';

    public function handle(BillingAutomation $automation): int
    {
        foreach ($automation->run() as $step => $count) {
            $this->line(str_pad(str_replace('_', ' ', $step), 20).$count);
        }
        // The staff see it under Automation, to know that cron works.
        Setting::write(['automation_ran_at' => now()->toIso8601String()]);

        return self::SUCCESS;
    }
}
