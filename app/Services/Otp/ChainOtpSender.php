<?php

declare(strict_types=1);

namespace App\Services\Otp;

use App\Enums\OtpChannel;
use App\Enums\OtpPurpose;

/**
 * OTP_DRIVER may list several senders ("telegram,log"): each channel goes to
 * the first one that supports it.
 */
final readonly class ChainOtpSender implements OtpSender
{
    /** @param  list<OtpSender>  $senders */
    public function __construct(private array $senders) {}

    public function supports(OtpChannel $channel): bool
    {
        return $this->for($channel) !== null;
    }

    public function send(string $phone, string $code, OtpPurpose $purpose, OtpChannel $channel): void
    {
        ($this->for($channel) ?? throw new OtpDeliveryFailed("No sender for {$channel->value}."))
            ->send($phone, $code, $purpose, $channel);
    }

    private function for(OtpChannel $channel): ?OtpSender
    {
        foreach ($this->senders as $sender) {
            if ($sender->supports($channel)) {
                return $sender;
            }
        }

        return null;
    }
}
