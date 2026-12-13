<?php

declare(strict_types=1);

namespace App\Exceptions;

use App\Enums\ErrorCode;

/**
 * A tenant-owned model was queried or written with no tenant in context.
 * This is a programming error (fail closed), rendered as a 500.
 */
final class MissingTenantContextException extends ApiException
{
    public function __construct()
    {
        parent::__construct(ErrorCode::TenantContextMissing);
    }
}
