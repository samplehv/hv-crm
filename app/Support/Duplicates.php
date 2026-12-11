<?php

namespace App\Support;

use App\Models\Client;
use App\Models\Contact;
use App\Models\User;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

/**
 * Duplicate check for clients (similar name, same GSTIN) and contacts (same mobile or email).
 * Only records the user can already see are named; nothing out of scope is revealed,
 * except that a GSTIN already on file is refused (GSTINs are public business identifiers).
 */
class Duplicates
{
    private const NOISE = ['m/s', 'ms', 'the', 'pvt', 'private', 'ltd', 'limited', 'llp', 'co', 'company', 'corp', 'corporation', 'inc', 'india', 'and'];

    public static function normalise(?string $name): string
    {
        $s = mb_strtolower((string) $name);
        $s = str_replace('&', ' and ', $s);
        $s = preg_replace('/\(.*?\)/u', ' ', $s);      // "(demo)", "(old)"
        $s = preg_replace('/[^\p{L}\p{N}\s]/u', ' ', $s);
        $words = array_filter(preg_split('/\s+/', $s), fn ($w) => $w !== '' && ! in_array($w, self::NOISE, true));

        return implode(' ', $words);
    }

    /** Visible clients that look like the same company. */
    public static function clients(User $user, string $name, ?string $gstin, ?int $exceptId = null): Collection
    {
        $key = self::normalise($name);

        return Client::visibleTo($user)->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->get(['id', 'name', 'city', 'gstin', 'type'])
            ->filter(fn ($c) => ($key !== '' && self::normalise($c->name) === $key) || ($gstin && $c->gstin === $gstin))->values();
    }

    /** Visible, not erased contacts with the same mobile or email. */
    public static function contacts(User $user, ?string $phone, ?string $email, ?int $exceptId = null): Collection
    {
        if (! $phone && ! $email) {
            return collect();
        }

        return Contact::visibleTo($user)->whereNull('erased_at')->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))
            ->where(fn ($w) => $w->when($phone, fn ($x) => $x->orWhere('phone', $phone))->when($email, fn ($x) => $x->orWhereRaw('lower(email) = ?', [mb_strtolower($email)])))
            ->with('client:id,name')->limit(5)->get();
    }

    /** Refuse a GSTIN that is already on another client, and ask to confirm look-alikes. */
    public static function guardClient(User $user, array $data, bool $confirmed, ?int $exceptId = null): void
    {
        if (! empty($data['gstin']) && Client::where('gstin', $data['gstin'])->when($exceptId, fn ($q) => $q->whereKeyNot($exceptId))->exists()) {
            throw ValidationException::withMessages(['gstin' => 'A client with this GSTIN is already in the CRM. Search for it, or ask your admin to share it with you.']);
        }
        $same = self::clients($user, $data['name'], $data['gstin'] ?? null, $exceptId);
        if ($same->isNotEmpty() && ! $confirmed) {
            session()->flash('duplicates', $same->map(fn ($c) => ['url' => route('clients.show', $c), 'label' => $c->name.($c->city ? ', '.$c->city : '')])->all());
            throw ValidationException::withMessages(['name' => 'This looks like a client that already exists. Open it instead, or tick "This is a different client" to save anyway.']);
        }
    }

    public static function guardContact(User $user, array $data, bool $confirmed, ?int $exceptId = null): void
    {
        $same = self::contacts($user, $data['phone'] ?? null, $data['email'] ?? null, $exceptId);
        if ($same->isNotEmpty() && ! $confirmed) {
            session()->flash('duplicates', $same->map(fn ($c) => ['url' => route('contacts.show', $c), 'label' => $c->name.($c->client ? ', '.$c->client->name : '')])->all());
            throw ValidationException::withMessages(['phone' => 'A contact with this mobile or email already exists. Open it instead, or tick "This is a different person" to save anyway.']);
        }
    }

    /** Admin report: groups of look-alike clients and contacts across the whole CRM. */
    public static function report(): array
    {
        $clients = Client::orderBy('name')->get(['id', 'name', 'city', 'gstin', 'type', 'branch_id'])
            ->groupBy(fn ($c) => $c->type.'|'.self::normalise($c->name))->filter(fn ($g) => $g->count() > 1)->values();
        $byGstin = Client::whereNotNull('gstin')->get(['id', 'name', 'gstin'])->groupBy('gstin')->filter(fn ($g) => $g->count() > 1)->values();
        $contacts = Contact::whereNull('erased_at')->get(['id', 'name', 'phone', 'email', 'client_id']);
        $byPhone = $contacts->whereNotNull('phone')->groupBy('phone')->filter(fn ($g) => $g->count() > 1);
        $byEmail = $contacts->whereNotNull('email')->groupBy(fn ($c) => mb_strtolower($c->email))->filter(fn ($g) => $g->count() > 1);

        $groups = fn (...$sets) => collect($sets)->flatMap(fn ($set) => $set->map(fn ($g) => $g->values())->values()->all())
            ->unique(fn ($g) => $g->pluck('id')->sort()->implode(','))->values();

        return ['clients' => $groups($clients, $byGstin), 'contacts' => $groups($byPhone, $byEmail)];
    }
}
