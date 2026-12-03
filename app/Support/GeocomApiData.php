<?php

namespace App\Support;

use App\Services\GeocomApiClient;
use Illuminate\Support\Carbon;
use Illuminate\Pagination\LengthAwarePaginator;

class GeocomApiData
{
    public static function allRecords(GeocomApiClient $api, string $path, array $query = []): array
    {
        $records = [];
        $page = 1;
        $lastPage = 1;

        do {
            $payload = $api->get($path, [...$query, 'page' => $page])->json();
            $records = [...$records, ...self::records($payload)];
            $lastPage = (int) ($payload['last_page'] ?? $payload['meta']['last_page'] ?? 1);
            $page++;
        } while ($page <= $lastPage);

        return $records;
    }

    public static function records($payload): array
    {
        if (! is_array($payload)) {
            return [];
        }

        $records = $payload['data'] ?? $payload;

        return is_array($records) && array_is_list($records) ? $records : [];
    }

    public static function list($payload): array
    {
        return self::records($payload);
    }

    public static function paginate($payload, int $perPage = 15): LengthAwarePaginator
    {
        $records = self::records($payload);
        $meta = is_array($payload) && is_array($payload['meta'] ?? null) ? $payload['meta'] : [];
        $apiPaginator = is_array($payload)
            && isset($payload['data'])
            && is_array($payload['data'])
            && ! array_is_list($payload)
            && (
                isset($payload['total'], $payload['per_page'], $payload['current_page'])
                || (isset($meta['total'], $meta['per_page'], $meta['current_page']))
                || (isset($payload['last_page'], $payload['per_page'], $payload['current_page']))
                || (isset($meta['last_page'], $meta['per_page'], $meta['current_page']))
            );
        $total = (int) ($meta['total'] ?? (is_array($payload) ? ($payload['total'] ?? count($records)) : count($records)));
        $perPage = max(1, (int) ($meta['per_page'] ?? (is_array($payload) ? ($payload['per_page'] ?? $perPage) : $perPage)));
        $currentPage = max(1, (int) ($meta['current_page'] ?? (is_array($payload) ? ($payload['current_page'] ?? request()->integer('page', 1)) : 1)));
        if (! $apiPaginator) {
            $records = array_slice($records, ($currentPage - 1) * $perPage, $perPage);
        }

        return new LengthAwarePaginator(
            $records,
            $total,
            $perPage,
            $currentPage,
            ['path' => request()->url(), 'query' => request()->query()]
        );
    }

    public static function value($payload): array
    {
        if (! is_array($payload)) {
            return [];
        }

        foreach (['data', 'user', 'usuario', 'combustible', 'orden', 'solicitud'] as $key) {
            if (isset($payload[$key]) && is_array($payload[$key])) {
                return $payload[$key];
            }
        }

        return $payload;
    }

    public static function unwrap($payload): array
    {
        if (! is_array($payload)) {
            return [];
        }

        foreach (['data', 'orden'] as $key) {
            if (isset($payload[$key]) && is_array($payload[$key])) {
                return self::unwrap($payload[$key]);
            }
        }

        return $payload;
    }

    public static function objects(array $records): array
    {
        return array_map(fn ($value) => self::objectify($value), $records);
    }

    private static function objectify($value)
    {
        if (! is_array($value)) {
            return $value;
        }
        if (array_is_list($value)) {
            return self::objects($value);
        }

        $object = [];
        foreach ($value as $key => $item) {
            if (is_array($item)) {
                $item = self::objectify($item);
            } elseif (is_string($item) && str_contains($key, 'fecha') && $item !== '') {
                $item = Carbon::parse($item);
            }
            $object[$key] = $item;
        }

        return (object) $object;
    }
}
