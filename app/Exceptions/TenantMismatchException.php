<?php

declare(strict_types=1);

namespace App\Exceptions;

use LogicException;

/**
 * An attempt to write a row that belongs to a different tenant than the one
 * in context, or to move a row to another tenant. Never expected at runtime;
 * rendered as a generic 500 so nothing about the other tenant leaks.
 */
final class TenantMismatchException extends LogicException
{
    public static function forModel(string $model, string $operation): self
    {
        return new self(sprintf('Refusing to %s %s: it belongs to another tenant.', $operation, $model));
    }
}
