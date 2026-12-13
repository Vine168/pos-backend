<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\ErrorCode;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;
use stdClass;
use Symfony\Component\HttpKernel\Exception\HttpExceptionInterface;
use Throwable;

/**
 * Turns every exception on API/webhook routes into the project-wide JSON shape:
 *
 *   { "message": "...", "code": "ORDER_ALREADY_PAID", "errors": { "field": ["..."] } }
 *
 * Framework HTTP errors get a generic translated message so internals (model
 * names, SQL, stack traces) never leak. Debug details are added only when
 * app.debug is on.
 */
final class ApiExceptionRenderer
{
    public static function shouldRender(Request $request): bool
    {
        return self::shouldRenderForPath($request) || $request->expectsJson();
    }

    public static function shouldRenderForPath(Request $request): bool
    {
        return $request->is('api', 'api/*', 'webhooks', 'webhooks/*');
    }

    public function __invoke(Throwable $e, Request $request): ?JsonResponse
    {
        if (! self::shouldRender($request)) {
            return null;
        }

        return match (true) {
            $e instanceof ApiException => $this->respond(
                $e->errorCode, $e->userMessage(), $e->httpStatus(), $e->errors, $e->headers, $e,
            ),
            $e instanceof ValidationException => $this->respond(
                ErrorCode::ValidationFailed, __('errors.validation_failed'), $e->status, $e->errors(), [], $e,
            ),
            $e instanceof AuthenticationException => $this->respond(
                ErrorCode::Unauthenticated, __('errors.unauthenticated'), 401, [], [], $e,
            ),
            $e instanceof HttpExceptionInterface => $this->fromHttpException($e),
            default => $this->respond(
                ErrorCode::ServerError, __('errors.server_error'), 500, [], [], $e,
            ),
        };
    }

    private function fromHttpException(HttpExceptionInterface&Throwable $e): JsonResponse
    {
        $status = $e->getStatusCode();
        $code = ErrorCode::fromStatus($status);

        return $this->respond($code, __($code->translationKey()), $status, [], $e->getHeaders(), $e);
    }

    /**
     * @param  array<string, mixed>  $errors
     * @param  array<string, mixed>  $headers
     */
    private function respond(
        ErrorCode $code,
        string $message,
        int $status,
        array $errors,
        array $headers,
        Throwable $e,
    ): JsonResponse {
        $body = [
            'message' => $message,
            'code' => $code->value,
            'errors' => $errors === [] ? new stdClass : $errors,
        ];

        if (config('app.debug') === true) {
            $body['debug'] = [
                'exception' => $e::class,
                'message' => $e->getMessage(),
                'file' => $e->getFile(),
                'line' => $e->getLine(),
            ];
        }

        return new JsonResponse($body, $status, $headers, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
    }
}
