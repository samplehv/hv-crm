<?php

namespace App\Support;

use App\Models\Client;
use App\Models\Contact;
use App\Models\Project;
use App\Models\User;
use Illuminate\Database\Eloquent\Model;

/**
 * "Recently viewed" for the search box. Kept in the server-side session only
 * (no table, nothing in the browser), and re-checked against visibleTo on every read.
 */
class Recent
{
    private const MAX = 8;

    private const TYPES = [
        'project' => [Project::class, 'projects.show'],
        'client' => [Client::class, 'clients.show'],
        'contact' => [Contact::class, 'contacts.show'],
    ];

    public static function push(Model $record): void
    {
        $type = array_search(get_class($record), array_map(fn ($t) => $t[0], self::TYPES), true);
        if ($type === false) {
            return;
        }
        $key = $type.':'.$record->getKey();
        $list = array_values(array_filter((array) session('recent', []), fn ($k) => $k !== $key));
        array_unshift($list, $key);
        session(['recent' => array_slice($list, 0, self::MAX)]);
    }

    /** @return array<int, array{type: string, label: string, url: string}> */
    public static function items(User $user): array
    {
        $keys = (array) session('recent', []);
        if (! $keys) {
            return [];
        }
        $ids = [];
        foreach ($keys as $k) {
            [$type, $id] = array_pad(explode(':', (string) $k, 2), 2, null);
            if (isset(self::TYPES[$type]) && ctype_digit((string) $id)) {
                $ids[$type][] = (int) $id;
            }
        }
        $found = [];
        foreach ($ids as $type => $list) {
            [$class] = self::TYPES[$type];
            $q = $class::visibleTo($user)->whereKey($list);
            if ($type === 'contact') {
                $q->whereNull('erased_at');
            }
            foreach ($q->get(['id', 'name']) as $r) {
                $found["$type:{$r->id}"] = $r;
            }
        }
        $out = [];
        foreach ($keys as $k) {
            if (isset($found[$k])) {
                $type = strtok($k, ':');
                $out[] = ['type' => ucfirst($type), 'label' => $found[$k]->name, 'url' => route(self::TYPES[$type][1], $found[$k])];
            }
        }

        return $out;
    }
}
