<?php

namespace App\Support;

use App\Models\AuditLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Writes the tamper-evident audit log. Each row stores the hash of the previous
 * row, so editing or removing a row breaks the chain (see verify()).
 * Never pass passwords, codes, tokens or full personal records in $meta.
 */
class Audit
{
    public static function log(string $action, ?Model $subject = null, array $meta = [], ?int $userId = null): void
    {
        $userId ??= auth()->id();
        $ip = request()?->ip();
        DB::transaction(function () use ($action, $subject, $meta, $userId, $ip) {
            // One writer at a time, or two rows could share a prev_hash and fork the chain.
            // Postgres: transaction-scoped advisory lock (row locks don't stop concurrent inserts).
            // SQLite: connections use IMMEDIATE transactions (config/database.php), one writer only.
            if (DB::getDriverName() === 'pgsql') {
                DB::select("SELECT pg_advisory_xact_lock(hashtext('audit_logs.chain'))");
            }
            $prev = AuditLog::query()->orderByDesc('id')->lockForUpdate()->value('hash');
            $row = [
                'user_id' => $userId,
                'action' => $action,
                'subject_type' => $subject ? class_basename($subject) : null,
                'subject_id' => $subject?->getKey(),
                'ip_hash' => $ip ? hash_hmac('sha256', $ip, (string) config('app.key')) : null,
                'meta' => $meta ? json_encode($meta, JSON_UNESCAPED_UNICODE) : null,
                'prev_hash' => $prev,
                'created_at' => now()->format('Y-m-d H:i:s'),
            ];
            $row['hash'] = self::hashRow($row);
            DB::table('audit_logs')->insert($row);
        });
    }

    public static function hashRow(array $row): string
    {
        return hash('sha256', implode('|', [
            $row['prev_hash'] ?? '', $row['user_id'] ?? '', $row['action'], $row['subject_type'] ?? '',
            $row['subject_id'] ?? '', $row['ip_hash'] ?? '', $row['meta'] ?? '', $row['created_at'],
        ]));
    }

    /** Returns the id of the first broken row, or null if the chain is intact. */
    public static function verify(): ?int
    {
        $prev = null;
        foreach (DB::table('audit_logs')->orderBy('id')->cursor() as $r) {
            $row = (array) $r;
            if ($row['prev_hash'] !== $prev || ! hash_equals($row['hash'], self::hashRow($row))) {
                return $row['id'];
            }
            $prev = $row['hash'];
        }

        return null;
    }
}
