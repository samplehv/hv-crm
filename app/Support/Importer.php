<?php

namespace App\Support;

use App\Models\Client;
use App\Models\Contact;
use App\Models\Project;
use App\Models\User;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Throwable;

/**
 * Imports clients, contacts and projects from rows read by SheetReader.
 * Preview runs the same code inside a transaction that is rolled back, so the
 * preview shows exactly what the real import will do.
 * Merge rules (ASSUMPTION J7): client by name, contact by phone or email, among
 * records the importer can see; a project with the same name for that client is skipped.
 * Owner (ASSUMPTION J8): "Owner email" column if it is someone the importer may assign, else the importer.
 */
class Importer
{
    /** Largest amount accepted anywhere: ₹1,000 crore. */
    public const MAX_MONEY = 1_000_00_00_000;

    public const COLUMNS = ['Client', 'Client type', 'City', 'Contact name', 'Designation', 'Phone', 'Email', 'Project', 'Pipeline', 'Value', 'Bid due', 'Tender ID', 'Source', 'Requirement type', 'Owner email'];

    /** @return array{rows: array, counts: array} */
    public static function run(array $rows, User $user, bool $commit): array
    {
        $result = ['rows' => [], 'counts' => ['clients_new' => 0, 'clients_merged' => 0, 'contacts_new' => 0, 'contacts_merged' => 0, 'projects_new' => 0, 'projects_skipped' => 0, 'errors' => 0]];
        // Owner email is honoured only for people allowed to reassign (same rule as ProjectController::assignOwner).
        $assignable = $user->hasPerm('projects.reassign')
            ? People::assignable($user)->keyBy(fn ($u) => mb_strtolower($u->email))
            : collect();

        DB::beginTransaction();
        try {
            foreach ($rows as $n => $r) {
                $notes = [];
                $errors = self::validate($r);
                if ($errors) {
                    $result['rows'][] = ['n' => $n, 'client' => $r['client'] ?? '', 'errors' => $errors, 'notes' => []];
                    $result['counts']['errors']++;
                    continue;
                }

                $owner = $assignable[mb_strtolower($r['owner email'] ?? '')] ?? $user;

                // Client
                $client = Client::visibleTo($user)->whereRaw('lower(name) = ?', [mb_strtolower($r['client'])])->first();
                if ($client) {
                    $result['counts']['clients_merged']++;
                    $notes[] = 'client exists';
                } else {
                    $client = new Client(['name' => $r['client'], 'type' => self::clientType($r['client type'] ?? ''), 'city' => self::opt($r, 'city', 80)]);
                    $client->owner_id = $owner->id;
                    $client->branch_id = $owner->branch_id;
                    $client->save();
                    $result['counts']['clients_new']++;
                    $notes[] = 'new client';
                }

                // Contact (personal data: DPDP source + date recorded)
                $contact = null;
                if (filled($r['contact name'] ?? null)) {
                    $phone = self::phone($r['phone'] ?? '');
                    $email = mb_strtolower(trim($r['email'] ?? ''));
                    $contact = Contact::visibleTo($user)->whereNull('erased_at')
                        ->where(fn ($w) => $w->when($phone, fn ($x) => $x->orWhere('phone', $phone))->when($email, fn ($x) => $x->orWhere('email', $email)))
                        ->when(! $phone && ! $email, fn ($q) => $q->whereRaw('1 = 0'))->first();
                    if ($contact) {
                        $result['counts']['contacts_merged']++;
                        $notes[] = 'contact exists';
                    } else {
                        $contact = new Contact(['client_id' => $client->id, 'name' => mb_substr($r['contact name'], 0, 120), 'designation' => self::opt($r, 'designation', 120),
                            'phone' => $phone ?: null, 'email' => $email ?: null, 'source' => 'Imported (HV records)', 'collected_on' => today()]);
                        $contact->owner_id = $owner->id;
                        $contact->branch_id = $owner->branch_id;
                        $contact->save();
                        $result['counts']['contacts_new']++;
                        $notes[] = 'new contact';
                    }
                }

                // Project
                if (filled($r['project'] ?? null)) {
                    $exists = Project::visibleTo($user)->where('client_id', $client->id)->whereRaw('lower(name) = ?', [mb_strtolower($r['project'])])->exists();
                    if ($exists) {
                        $result['counts']['projects_skipped']++;
                        $notes[] = 'project already exists, skipped';
                    } else {
                        $pipeline = mb_strtolower($r['pipeline'] ?? '') === 'direct' ? 'direct' : 'tender';
                        $p = new Project([
                            'name' => mb_substr($r['project'], 0, 200), 'pipeline' => $pipeline, 'client_id' => $client->id, 'contact_id' => $contact?->id,
                            'value' => self::money($r['value'] ?? ''), 'bid_due' => self::date($r['bid due'] ?? ''), 'tender_ref' => self::opt($r, 'tender id', 80),
                            'source' => self::pick($r['source'] ?? '', config('crm.sources')), 'requirement_type' => self::pick($r['requirement type'] ?? '', config('crm.requirement_types')),
                        ]);
                        $p->stage = array_key_first(config("crm.pipelines.$pipeline.stages"));
                        $p->owner_id = $owner->id;
                        $p->branch_id = $owner->branch_id;
                        $p->last_activity_at = now();
                        $p->save();
                        $result['counts']['projects_new']++;
                        $notes[] = 'new project, owner '.$owner->name;
                    }
                }
                $result['rows'][] = ['n' => $n, 'client' => $r['client'], 'errors' => [], 'notes' => $notes];
            }
            $commit ? DB::commit() : DB::rollBack();
        } catch (Throwable $e) {
            DB::rollBack();
            throw $e;
        }

        return $result;
    }

    private static function validate(array $r): array
    {
        $e = [];
        if (blank($r['client'] ?? null)) {
            $e[] = 'Client is empty';
        } elseif (mb_strlen($r['client']) > 160) {
            $e[] = 'Client name is too long';
        }
        if (filled($r['email'] ?? null) && ! filter_var(trim($r['email']), FILTER_VALIDATE_EMAIL)) {
            $e[] = 'Email is not valid';
        }
        if (filled($r['phone'] ?? null) && ! self::phone($r['phone'])) {
            $e[] = 'Phone is not valid';
        }
        if (filled($r['value'] ?? null) && self::money($r['value']) === null) {
            $e[] = 'Value is not a number';
        }
        if (filled($r['bid due'] ?? null) && ! self::date($r['bid due'])) {
            $e[] = 'Bid due is not a date (use DD-MM-YYYY)';
        }

        return $e;
    }

    private static function opt(array $r, string $k, int $max): ?string
    {
        $v = trim($r[$k] ?? '');

        return $v === '' ? null : mb_substr($v, 0, $max);
    }

    private static function clientType(string $v): string
    {
        $v = mb_strtolower(trim($v));

        return array_key_exists($v, Client::TYPES) ? $v : 'client';
    }

    private static function pick(string $v, array $allowed): ?string
    {
        foreach ($allowed as $a) {
            if (mb_strtolower($a) === mb_strtolower(trim($v))) {
                return $a;
            }
        }

        return trim($v) === '' ? null : 'Other';
    }

    /** Indian numbers: 10 digits, optional +91 / 0. Returns +91XXXXXXXXXX or the digits for landlines. */
    public static function phone(string $v): ?string
    {
        $d = preg_replace('/\D/', '', $v);
        if (strlen($d) === 12 && str_starts_with($d, '91')) {
            $d = substr($d, 2);
        } elseif (strlen($d) === 11 && str_starts_with($d, '0')) {
            $d = substr($d, 1);
        }

        return strlen($d) === 10 ? '+91'.$d : null;
    }

    /** "1,25,000", "12.5 L", "1.2 Cr", "₹ 50000" -> rupees. */
    public static function money(string $v): ?int
    {
        $s = mb_strtolower(str_replace([',', '₹', 'rs.', 'rs', ' '], '', trim($v)));
        if ($s === '') {
            return null;
        }
        $mult = 1;
        if (preg_match('/(cr|crore)$/', $s)) {
            $mult = 1_00_00_000;
        } elseif (preg_match('/(l|lakh|lac|lakhs)$/', $s)) {
            $mult = 1_00_000;
        }
        $num = preg_replace('/[a-z]+$/', '', $s);
        // Plain decimals only (no "1e20", no sign), and at most ₹1,000 Cr, so nothing overflows (F-23).
        if (! preg_match('/^\d{1,15}(\.\d{1,4})?$/', $num)) {
            return null;
        }
        $value = round((float) $num * $mult);

        return $value <= self::MAX_MONEY ? (int) $value : null;
    }

    /** DD-MM-YYYY, DD/MM/YYYY, YYYY-MM-DD, or an Excel date number. */
    public static function date(string $v): ?string
    {
        $v = trim($v);
        if ($v === '') {
            return null;
        }
        if (is_numeric($v) && $v > 20000 && $v < 80000) {
            return Carbon::create(1899, 12, 30)->addDays((int) $v)->toDateString();
        }
        foreach (['d-m-Y', 'd/m/Y', 'Y-m-d', 'd.m.Y', 'd M Y', 'd-M-Y', 'd-M-y'] as $f) {
            $d = \DateTime::createFromFormat('!'.$f, $v);
            $err = \DateTime::getLastErrors();
            if ($d && (! $err || ($err['warning_count'] === 0 && $err['error_count'] === 0)) && (int) $d->format('Y') > 1990) {
                return $d->format('Y-m-d');
            }
        }

        return null;
    }
}
