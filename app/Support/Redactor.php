<?php

namespace App\Support;

use Illuminate\Support\Facades\DB;

/**
 * DPDP erasure: people's names, phones and emails also get typed into free-text
 * notes that aren't linked to the contact. Before a contact is erased, this
 * replaces those mentions with "[erased]" across the CRM's free-text columns (C-3).
 */
class Redactor
{
    public const MARK = '[erased]';

    /** table => free-text columns that may mention a person. */
    private const COLUMNS = [
        'activities' => ['body'],
        'tasks' => ['title'],
        'projects' => ['clarifications'],
        'project_changes' => ['old_value', 'new_value'],
        'quotes' => ['notes', 'decision_note'],
        'service_tickets' => ['title', 'description', 'resolution'],
        'amc_contracts' => ['notes'],
        'alerts' => ['title', 'detail'],
        'data_requests' => ['note'],
    ];

    /** @return int number of rows changed */
    public static function person(?string $name, ?string $phone, ?string $email): int
    {
        $terms = [];
        $name = trim((string) $name);
        if (mb_strlen($name) >= 4) {
            $terms[] = $name; // full name as stored; a lone short word would hit unrelated text
        }
        if ($email = trim((string) $email)) {
            $terms[] = $email;
        }
        $digits = preg_replace('/\D/', '', (string) $phone);
        if (strlen($digits) >= 10) {
            $terms[] = substr($digits, -10); // the 10-digit mobile, however it was typed around
        }
        if (! $terms) {
            return 0;
        }

        $changed = 0;
        foreach (self::COLUMNS as $table => $cols) {
            $q = DB::table($table)->where(function ($w) use ($cols, $terms) {
                foreach ($cols as $c) {
                    foreach ($terms as $t) {
                        // Pre-filter only (any % or _ in the term just widens it); the exact replace is below.
                        $w->orWhereRaw("lower($c) like ?", ['%'.mb_strtolower($t).'%']);
                    }
                }
            });
            foreach ($q->get(array_merge(['id'], $cols)) as $row) {
                $update = [];
                foreach ($cols as $c) {
                    if ($row->{$c} === null) {
                        continue;
                    }
                    $new = $row->{$c};
                    foreach ($terms as $t) {
                        $new = str_ireplace($t, self::MARK, $new);
                    }
                    if ($new !== $row->{$c}) {
                        $update[$c] = $new;
                    }
                }
                if ($update) {
                    DB::table($table)->where('id', $row->id)->update($update);
                    $changed++;
                }
            }
        }

        return $changed;
    }
}
