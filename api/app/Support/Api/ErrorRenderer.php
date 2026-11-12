<?php

namespace App\Support\Api;

use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Symfony\Component\HttpKernel\Exception\MethodNotAllowedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;
use Throwable;

/**
 * Renders every error under api/* as the envelope from 04-API-DESIGN.md:
 *   {"error": {"code": "…", "message": "…", "fields": {"field": ["…"]}}}
 * Messages are translated (lang/<locale>/errors.php). Unknown errors never expose details.
 */
final class ErrorRenderer
{
    public static function render(Throwable $e, Request $request): ?JsonResponse
    {
        if (! $request->is('api/*')) {
            return null;
        }

        return match (true) {
            $e instanceof ApiError => self::respond($e->errorCode, __($e->messageKey), $e->status, headers: $e->headers()),
            $e instanceof ValidationException => self::respond(
                'validation_failed',
                __('errors.validation_failed'),
                422,
                ['fields' => $e->errors()],
            ),
            $e instanceof AuthenticationException => self::respond('unauthenticated', __('errors.unauthenticated'), 401),
            $e instanceof AuthorizationException,
            $e instanceof AccessDeniedHttpException => self::respond('forbidden', __('errors.forbidden'), 403),
            $e instanceof ModelNotFoundException,
            $e instanceof NotFoundHttpException => self::respond('not_found', __('errors.not_found'), 404),
            $e instanceof MethodNotAllowedHttpException => self::respond(
                'method_not_allowed',
                __('errors.method_not_allowed'),
                405,
                headers: $e->getHeaders(),
            ),
            $e instanceof ThrottleRequestsException => self::respond(
                'rate_limited',
                __('errors.rate_limited'),
                429,
                headers: $e->getHeaders(),
            ),
            $e instanceof HttpExceptionInterface && $e->getStatusCode() < 500 => self::fromStatus($e),
            default => self::respond('server_error', __('errors.server_error'), 500),
        };
    }

    /** A generic HTTP exception (for example abort(403)) mapped by its status code. */
    private static function fromStatus(HttpExceptionInterface $e): JsonResponse
    {
        $code = match ($e->getStatusCode()) {
            401 => 'unauthenticated',
            403 => 'forbidden',
            404 => 'not_found',
            405 => 'method_not_allowed',
            429 => 'rate_limited',
            default => 'bad_request',
        };

        return self::respond($code, __("errors.$code"), $e->getStatusCode(), headers: $e->getHeaders());
    }

    /**
     * @param  array<string, mixed>  $extra
     * @param  array<array-key, mixed>  $headers
     */
    private static function respond(string $code, mixed $message, int $status, array $extra = [], array $headers = []): JsonResponse
    {
        return new JsonResponse(
            ['error' => ['code' => $code, 'message' => is_string($message) ? $message : $code] + $extra],
            $status,
            $headers,
        );
    }
}
