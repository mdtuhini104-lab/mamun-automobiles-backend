<?php

namespace App\Traits;

use Illuminate\Http\JsonResponse;

trait ApiResponseTrait
{
    protected function successResponse($data = [], string $message = 'Request successful', int $code = 200, array $meta = []): JsonResponse
    {
        return response()->json([
            'success' => true,
            'message' => $message,
            'data' => $data,
            'meta' => $meta,
        ], $code);
    }

    protected function errorResponse(string $message = 'Request failed', int $code = 400, $errors = []): JsonResponse
    {
        if (! config('app.debug') && ($code >= 500 || $this->containsTechnicalDetails($message))) {
            $message = $code >= 500
                ? 'An unexpected server error occurred.'
                : 'The request could not be completed.';
        }

        $response = [
            'success' => false,
            'message' => $message,
        ];

        if (! empty($errors)) {
            $response['errors'] = $errors;
        }

        return response()->json($response, $code);
    }

    private function containsTechnicalDetails(string $message): bool
    {
        $message = strtolower($message);
        foreach ([
            'sqlstate[',
            'pdoexception',
            'queryexception',
            'illuminate\\database',
            'select ',
            'insert into ',
            'update ',
            'delete from ',
            'unknown column',
            'no such table',
            'connection refused',
            'could not connect',
            'database connection',
            'access denied for user',
            'mysql server',
            'mariadb',
            'postgresql',
            'sqlite',
            'redis',
            'duplicate entry',
            'constraint violation',
            'stack trace',
            'target class [',
            'call to undefined',
            'undefined array key',
            'typeerror',
            'errorexception',
            '/var/www/',
            '/var/task/',
            '/vercel/',
        ] as $fragment) {
            if (str_contains($message, $fragment)) {
                return true;
            }
        }

        return false;
    }
}
