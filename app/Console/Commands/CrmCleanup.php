<?php

namespace App\Console\Commands;

use App\Models\LoginCode;
use App\Models\TrustedDevice;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Storage;

/**
 * Daily housekeeping (C-5): import files left behind when someone abandons the
 * preview (they hold names, phones and emails), old sign-in codes and expired
 * trusted devices. Keeps personal data only as long as it is needed (DPDP s.8(7)).
 */
class CrmCleanup extends Command
{
    protected $signature = 'crm:cleanup';

    protected $description = 'Delete abandoned import files, old sign-in codes and expired trusted devices';

    public function handle(): int
    {
        $disk = Storage::disk('local');
        $cutoff = now()->subDay()->getTimestamp();
        $files = 0;
        foreach ($disk->files('imports') as $path) {
            if ($disk->lastModified($path) < $cutoff) {
                $disk->delete($path);
                $files++;
            }
        }
        $codes = LoginCode::where('created_at', '<', now()->subDay())->delete();
        $devices = TrustedDevice::where('expires_at', '<', now())->delete();
        $this->info("Removed $files import file(s), $codes sign-in code(s), $devices expired device(s).");

        return self::SUCCESS;
    }
}
