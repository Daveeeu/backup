<?php

namespace App\Support\Http;

use Illuminate\Http\JsonResponse;
use Symfony\Component\HttpFoundation\Response;

class ApiResponse
{
    public static function success(
        mixed $data = null,
        string $message = 'OK',
        int $status = Response::HTTP_OK,
        array $meta = [],
    ): JsonResponse {
        return response()->json(array_filter([
            'success' => true,
            'message' => $message,
            'data' => $data ?? new \stdClass,
            'meta' => $meta !== [] ? $meta : null,
        ], static fn (mixed $value): bool => $value !== null), $status);
    }

    /**
     * @param  array<string, mixed>  $errors
     * @param  array<string, mixed>  $meta
     */
    public static function error(
        string $message,
        int $status = Response::HTTP_BAD_REQUEST,
        array $errors = [],
        array $meta = [],
    ): JsonResponse {
        return response()->json(array_filter([
            'success' => false,
            'message' => $message,
            'errors' => $errors !== [] ? $errors : null,
            'meta' => $meta !== [] ? $meta : null,
        ], static fn (mixed $value): bool => $value !== null), $status);
    }
}
