<?php

namespace App\Console\Commands;

use App\Support\Alerts;
use Illuminate\Console\Command;

class CrmAlerts extends Command
{
    protected $signature = 'crm:alerts {--summary : Also send the daily summary email}';

    protected $description = 'Create due-date, EMD/PBG, stale-project and overdue-task alerts';

    public function handle(): int
    {
        $n = Alerts::generate();
        $this->info("$n new alert(s).");
        if ($this->option('summary')) {
            $this->info(Alerts::sendSummaries().' summary email(s) sent.');
        }

        return self::SUCCESS;
    }
}
