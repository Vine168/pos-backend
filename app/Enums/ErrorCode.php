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
    case InvalidLogin = 'INVALID_LOGIN';
    case LoginLocked = 'LOGIN_LOCKED';
    case SetupTokenInvalid = 'SETUP_TOKEN_INVALID';

    // Orders, payments & shifts
    case IdConflict = 'ID_CONFLICT';
    case OrderNotEditable = 'ORDER_NOT_EDITABLE';
    case OrderVersionConflict = 'ORDER_VERSION_CONFLICT';
    case OrderAlreadyPaid = 'ORDER_ALREADY_PAID';
    case OrderClosed = 'ORDER_CLOSED';
    case OrderHasPayments = 'ORDER_HAS_PAYMENTS';
    case OrderHasDiscount = 'ORDER_HAS_DISCOUNT';
    case OrderNotPaid = 'ORDER_NOT_PAID';
    case ProductUnavailable = 'PRODUCT_UNAVAILABLE';
    case InvalidModifiers = 'INVALID_MODIFIERS';
    case PriceMismatch = 'PRICE_MISMATCH';
    case ManagerApprovalRequired = 'MANAGER_APPROVAL_REQUIRED';
    case ManagerApprovalInvalid = 'MANAGER_APPROVAL_INVALID';
    case ShiftNotOpen = 'SHIFT_NOT_OPEN';
    case ShiftAlreadyOpen = 'SHIFT_ALREADY_OPEN';
    case ShiftClosed = 'SHIFT_CLOSED';
    case VarianceNoteRequired = 'VARIANCE_NOTE_REQUIRED';
    case InsufficientTender = 'INSUFFICIENT_TENDER';
    case AmountExceedsDue = 'AMOUNT_EXCEEDS_DUE';
    case RefundExceedsPaid = 'REFUND_EXCEEDS_PAID';
    case PaymentMethodNotSupported = 'PAYMENT_METHOD_NOT_SUPPORTED';

    // Payment gateways
    case PaymentGatewayError = 'PAYMENT_GATEWAY_ERROR';
    case WebhookSignatureInvalid = 'WEBHOOK_SIGNATURE_INVALID';

    // Modules
    case ModuleNotEnabled = 'MODULE_NOT_ENABLED';
    case TableNotFound = 'TABLE_NOT_FOUND';
    case ItemAlreadySent = 'ITEM_ALREADY_SENT';
    case KitchenItemUnavailable = 'KITCHEN_ITEM_UNAVAILABLE';
    case QrMenuUnavailable = 'QR_MENU_UNAVAILABLE';
    case QrOrderingClosed = 'QR_ORDERING_CLOSED';
    case PlanLimitReached = 'PLAN_LIMIT_REACHED';
    case TaxIdentityMissing = 'TAX_IDENTITY_MISSING';
    case TaxDocumentExists = 'TAX_DOCUMENT_EXISTS';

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
            self::StaffLocked, self::LoginLocked => 423,
            self::InvalidLogin, self::SetupTokenInvalid => 401,
            self::ExchangeRateNotSet => 409,
            self::IdConflict, self::OrderNotEditable, self::OrderVersionConflict, self::OrderAlreadyPaid, self::OrderClosed, self::OrderHasPayments, self::OrderHasDiscount, self::OrderNotPaid, self::ShiftNotOpen, self::ShiftAlreadyOpen, self::ShiftClosed => 409,
            self::ProductUnavailable, self::InvalidModifiers, self::PriceMismatch, self::ManagerApprovalInvalid, self::VarianceNoteRequired, self::InsufficientTender, self::AmountExceedsDue, self::RefundExceedsPaid, self::PaymentMethodNotSupported => 422,
            self::ManagerApprovalRequired => 403,
            self::PaymentGatewayError => 502,
            self::WebhookSignatureInvalid => 401,
            self::ModuleNotEnabled => 403,
            self::TableNotFound => 422,
            self::ItemAlreadySent => 422,
            self::KitchenItemUnavailable => 422,
            self::QrMenuUnavailable => 404,
            self::QrOrderingClosed => 409,
            self::PlanLimitReached => 403,
            self::TaxIdentityMissing => 422,
            self::TaxDocumentExists => 409,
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
