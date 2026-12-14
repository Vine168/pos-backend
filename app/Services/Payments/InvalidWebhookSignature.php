<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;

final class InvalidWebhookSignature extends ApiException
{
    public function __construct()
    {
        parent::__construct(ErrorCode::WebhookSignatureInvalid);
    }
}
