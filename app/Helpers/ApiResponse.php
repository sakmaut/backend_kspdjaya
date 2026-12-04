<?php

namespace App\Helpers;

use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Resources\Json\ResourceCollection;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

class ApiResponse
{
    public static function run(callable $fn, string $message = 'Success', int $code = 200): JsonResponse
    {
        try {
            return self::success($fn(), $message, $code);
        } catch (ValidationException $e) {
            return self::error($e->getMessage(), 422, $e->errors());
        } catch (ModelNotFoundException $e) {
            return self::error('Data tidak ditemukan', 404);
        } catch (HttpExceptionInterface $e) {
            return self::error($e->getMessage() ?: 'Error', $e->getStatusCode());
        } catch (Throwable $e) {
            report($e);
            
            $status = (int) $e->getCode();
            if ($status >= 400 && $status < 500) {
                return self::error($e->getMessage(), $status);
            }

            return self::error(config('app.debug') ? $e->getMessage() : 'Terjadi kesalahan pada server');
        }
    }

    public static function success($data = null, string $message = 'Success', int $code = 200): JsonResponse
    {
        $response = [
            'status'  => $code,
            'message' => $message,
        ];

        if ($data !== null) {
            $response['data'] = $data;

            if ($paginator = self::resolvePaginator($data)) {
                $response['pagination'] = [
                    'current_page'  => $paginator->currentPage(),
                    'per_page'      => $paginator->perPage(),
                    'total'         => $paginator->total(),
                    'last_page'     => $paginator->lastPage(),
                    'from'          => $paginator->firstItem(),
                    'to'            => $paginator->lastItem(),
                    'next_page_url' => $paginator->nextPageUrl(),
                    'prev_page_url' => $paginator->previousPageUrl(),
                ];
            }
        }

        return response()->json($response, $code);
    }

    public static function error(string $message = 'Error', int $code = 500, $errors = null): JsonResponse
    {
        $code = $code >= 100 && $code <= 599 ? $code : 500;

        return response()->json([
            'status'  => $code,
            'message' => $message,
            'errors'  => $errors,
        ], $code);
    }

    protected static function resolvePaginator($data): ?LengthAwarePaginator
    {
        if ($data instanceof ResourceCollection) {
            $data = $data->resource;
        }

        return $data instanceof LengthAwarePaginator ? $data : null;
    }
}
