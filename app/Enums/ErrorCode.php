<?php

declare(strict_types=1);

namespace App\Enums;

/**
 * Machine-readable error codes returned in the `code` field of every API error.
 * Clients switch on these; never rename a case that has shipped in v1.
 * Messages live in lang/{locale}/errors.php under the lower-cased code.
 */
enum ErrorCode: string
{
    case ValidationFailed = 'VALIDATION_FAILED';
    case Unauthenticated = 'UNAUTHENTICATED';
    case Forbidden = 'FORBIDDEN';
    case NotFound = 'NOT_FOUND';
    case MethodNotAllowed = 'METHOD_NOT_ALLOWED';
    case Conflict = 'CONFLICT';
    case PayloadTooLarge = 'PAYLOAD_TOO_LARGE';
    case TooManyRequests = 'TOO_MANY_REQUESTS';
    case ServiceUnavailable = 'SERVICE_UNAVAILABLE';
    case HttpError = 'HTTP_ERROR';
    case ServerError = 'SERVER_ERROR';
    case TenantContextMissing = 'TENANT_CONTEXT_MISSING';

    // Devices & staff
    case InvalidPairingCode = 'INVALID_PAIRING_CODE';
    case DeviceRevoked = 'DEVICE_REVOKED';
    case NotADevice = 'NOT_A_DEVICE';
    case TenantSuspended = 'TENANT_SUSPENDED';
    case InvalidPin = 'INVALID_PIN';
    case StaffLocked = 'STAFF_LOCKED';
    case StaffNotAllowedHere = 'STAFF_NOT_ALLOWED_HERE';
    case StaffSessionRequired = 'STAFF_SESSION_REQUIRED';
    case ExchangeRateNotSet = 'EXCHANGE_RATE_NOT_SET';

    public function defaultStatus(): int
    {
        return match ($this) {
            self::ValidationFailed => 422,
            self::Unauthenticated => 401,
            self::Forbidden => 403,
            self::NotFound => 404,
            self::MethodNotAllowed => 405,
            self::Conflict => 409,
            self::PayloadTooLarge => 413,
            self::TooManyRequests => 429,
            self::ServiceUnavailable => 503,
            self::HttpError => 400,
            self::ServerError, self::TenantContextMissing => 500,
            self::InvalidPairingCode, self::InvalidPin, self::StaffNotAllowedHere => 422,
            self::DeviceRevoked, self::StaffSessionRequired => 401,
            self::NotADevice, self::TenantSuspended => 403,
            self::StaffLocked => 423,
            self::ExchangeRateNotSet => 409,
        };
    }

    public static function fromStatus(int $status): self
    {
        return match ($status) {
            401 => self::Unauthenticated,
            403 => self::Forbidden,
            404 => self::NotFound,
            405 => self::MethodNotAllowed,
            409 => self::Conflict,
            413 => self::PayloadTooLarge,
            422 => self::ValidationFailed,
            429 => self::TooManyRequests,
            503 => self::ServiceUnavailable,
            default => $status >= 500 ? self::ServerError : self::HttpError,
        };
    }

    public function translationKey(): string
    {
        return 'errors.'.strtolower($this->value);
    }
}
