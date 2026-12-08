<?php

namespace App\Http\Responses;

use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Http\JsonResponse;

/**
 * Bentuk response JSON yang seragam untuk seluruh endpoint API.
 *
 * Sukses:
 *   { "success": true, "message": "...", "data": ..., "meta": {...} }
 * Gagal:
 *   { "success": false, "message": "...", "errors": {...} }
 *
 * `meta` hanya muncul pada response berpaginasi.
 */
class ApiResponse
{
    /**
     * @param  array<string, mixed>|null  $meta
     */
    public static function success(
        mixed $data = null,
        string $message = 'OK',
        int $status = 200,
        ?array $meta = null
    ): JsonResponse {
        $payload = [
            'success' => true,
            'message' => $message,
            'data' => $data,
        ];

        if ($meta !== null) {
            $payload['meta'] = $meta;
        }

        return response()->json($payload, $status);
    }

    /**
     * Response untuk data berpaginasi: item di `data`, ringkasan di `meta`.
     *
     * @param  array<string, mixed>  $extraMeta  meta tambahan (mis. info tipe aset)
     */
    public static function paginated(
        LengthAwarePaginator $paginator,
        mixed $items,
        string $message = 'OK',
        array $extraMeta = []
    ): JsonResponse {
        return self::success($items, $message, 200, self::meta($paginator) + $extraMeta);
    }

    /**
     * @param  array<string, mixed>  $errors
     */
    public static function error(
        string $message,
        int $status = 400,
        array $errors = []
    ): JsonResponse {
        $payload = [
            'success' => false,
            'message' => $message,
        ];

        if ($errors !== []) {
            $payload['errors'] = $errors;
        }

        return response()->json($payload, $status);
    }

    /**
     * @return array<string, mixed>
     */
    public static function meta(LengthAwarePaginator $paginator): array
    {
        return [
            'current_page' => $paginator->currentPage(),
            'per_page' => $paginator->perPage(),
            'total' => $paginator->total(),
            'last_page' => $paginator->lastPage(),
            'from' => $paginator->firstItem(),
            'to' => $paginator->lastItem(),
        ];
    }
}
