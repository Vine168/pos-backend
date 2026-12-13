<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\ErrorCode;
use RuntimeException;
use Throwable;

/**
 * Base class for expected, client-facing errors (e.g. ORDER_ALREADY_PAID).
 * Rendered by ApiExceptionRenderer as { message, code, errors }.
 *
 * Domain exceptions should extend this and pass their own ErrorCode. The
 * message is resolved from lang/{locale}/errors.php unless one is given.
 */
class ApiException extends RuntimeException
{
    /**
     * @param  array<string, list<string>>  $errors  field => messages
     * @param  array<string, string|int>  $replace  translation placeholders
     * @param  array<string, string>  $headers
     */
    public function __construct(
        public readonly ErrorCode $errorCode,
        ?string $message = null,
        public readonly ?int $status = null,
        public readonly array $errors = [],
        public readonly array $replace = [],
        public readonly array $headers = [],
        ?Throwable $previous = null,
    ) {
        parent::__construct($message ?? '', 0, $previous);
    }

    public function httpStatus(): int
    {
        return $this->status ?? $this->errorCode->defaultStatus();
    }

    public function userMessage(): string
    {
        if ($this->getMessage() !== '') {
            return $this->getMessage();
        }

        return __($this->errorCode->translationKey(), $this->replace);
    }
}
