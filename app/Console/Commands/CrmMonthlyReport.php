<?php

namespace App\Console\Commands;

use App\Mail\MonthlyReportMail;
use App\Models\User;
use App\Support\Performance;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Mail;

/** J16: emails last month's headline numbers and the report link to the director and admin. */
class CrmMonthlyReport extends Command
{
    protected $signature = 'crm:monthly-report';

    protected $description = "Email last month's sales summary to the director and admin";

    public function handle(): int
    {
        $month = today()->subMonthNoOverflow()->startOfMonth();
        $to = $month->copy()->endOfMonth();
        $sent = 0;
        foreach (User::where('is_active', true)->whereIn('role', config('crm.super_roles'))->get() as $u) {
            Mail::to($u->email)->send(new MonthlyReportMail($u->name, $month, Performance::summary($u, $month, $to)));
            $sent++;
        }
        $this->info("$sent report email(s) sent for ".$month->format('F Y').'.');

        return self::SUCCESS;
    }
}
