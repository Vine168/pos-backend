<?php

declare(strict_types=1);

namespace App\Services\Payments;

use App\Enums\ErrorCode;
use App\Exceptions\ApiException;
use Illuminate\Contracts\Container\Container;

/**
 * Looks up enabled gateways from config/payments.php.
 */
final readonly class PaymentGateways
{
    public function __construct(private Container $container) {}

    public function get(string $name): ?PaymentGateway
    {
        /** @var array{class?: class-string<PaymentGateway>, enabled?: bool}|null $config */
        $config = config("payments.gateways.{$name}");

        if (! is_array($config) || ! ($config['enabled'] ?? false) || ! isset($config['class'])) {
            return null;
        }

        return $this->container->make($config['class']);
    }

    /** The gateway for KHQR, or PAYMENT_METHOD_NOT_SUPPORTED when none is set up. */
    public function khqr(): PaymentGateway
    {
        return $this->get((string) config('payments.khqr_gateway'))
            ?? throw new ApiException(ErrorCode::PaymentMethodNotSupported);
    }
}
