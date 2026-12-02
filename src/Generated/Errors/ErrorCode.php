<?php

declare(strict_types=1);

namespace Puntjes\Generated\Errors;

/**
 * Every error code the API documents, generated from the x-error-codes of spec/api.json. Do not edit.
 */
enum ErrorCode: string
{
    case AppleWalletUnavailable = 'APPLE_WALLET_UNAVAILABLE';
    case BatchTooLarge = 'BATCH_TOO_LARGE';
    case BranchInactive = 'BRANCH_INACTIVE';
    case BranchNotFound = 'BRANCH_NOT_FOUND';
    case BranchRequired = 'BRANCH_REQUIRED';
    case CardSendThrottled = 'CARD_SEND_THROTTLED';
    case ClientLimitReached = 'CLIENT_LIMIT_REACHED';
    case ClientNotPartnerMade = 'CLIENT_NOT_PARTNER_MADE';
    case CodeAlreadyUsed = 'CODE_ALREADY_USED';
    case CodeCancelled = 'CODE_CANCELLED';
    case CodeExpired = 'CODE_EXPIRED';
    case ConnectionExpired = 'CONNECTION_EXPIRED';
    case ConnectionNotFound = 'CONNECTION_NOT_FOUND';
    case CustomerAlreadyLinked = 'CUSTOMER_ALREADY_LINKED';
    case CustomerDeactivated = 'CUSTOMER_DEACTIVATED';
    case CustomerEmailSuppressed = 'CUSTOMER_EMAIL_SUPPRESSED';
    case CustomerHasNoEmail = 'CUSTOMER_HAS_NO_EMAIL';
    case CustomerNotFound = 'CUSTOMER_NOT_FOUND';
    case ExternalIdDuplicate = 'EXTERNAL_ID_DUPLICATE';
    case ExternalIdNotFound = 'EXTERNAL_ID_NOT_FOUND';
    case FeatureNotEnabled = 'FEATURE_NOT_ENABLED';
    case Forbidden = 'FORBIDDEN';
    case GiftCardAlreadyLoaded = 'GIFT_CARD_ALREADY_LOADED';
    case GiftCardAmountLeftTooLow = 'GIFT_CARD_AMOUNT_LEFT_TOO_LOW';
    case GiftCardAmountOutOfBounds = 'GIFT_CARD_AMOUNT_OUT_OF_BOUNDS';
    case GiftCardCancelled = 'GIFT_CARD_CANCELLED';
    case GiftCardEnded = 'GIFT_CARD_ENDED';
    case GiftCardNotFound = 'GIFT_CARD_NOT_FOUND';
    case GiftCardRedeemUndone = 'GIFT_CARD_REDEEM_UNDONE';
    case GiftCardRedeemUndoNotAllowed = 'GIFT_CARD_REDEEM_UNDO_NOT_ALLOWED';
    case GiftCardUndoNotAllowed = 'GIFT_CARD_UNDO_NOT_ALLOWED';
    case IdempotencyKeyConflict = 'IDEMPOTENCY_KEY_CONFLICT';
    case IdentifierDuplicate = 'IDENTIFIER_DUPLICATE';
    case InsufficientBalance = 'INSUFFICIENT_BALANCE';
    case InternalError = 'INTERNAL_ERROR';
    case InvalidClient = 'INVALID_CLIENT';
    case InvalidClientSecret = 'INVALID_CLIENT_SECRET';
    case InvalidJson = 'INVALID_JSON';
    case LoyaltyCardLimitReached = 'LOYALTY_CARD_LIMIT_REACHED';
    case LoyaltyCardNotFound = 'LOYALTY_CARD_NOT_FOUND';
    case MarketingConsentUnderAge = 'MARKETING_CONSENT_UNDER_AGE';
    case MethodNotAllowed = 'METHOD_NOT_ALLOWED';
    case NoWallet = 'NO_WALLET';
    case OutOfStock = 'OUT_OF_STOCK';
    case PlanLimitExceeded = 'PLAN_LIMIT_EXCEEDED';
    case ProductExternalIdDuplicate = 'PRODUCT_EXTERNAL_ID_DUPLICATE';
    case ProductNotFound = 'PRODUCT_NOT_FOUND';
    case RateLimited = 'RATE_LIMITED';
    case RedemptionLimitReached = 'REDEMPTION_LIMIT_REACHED';
    case RedemptionNotFound = 'REDEMPTION_NOT_FOUND';
    case RewardNotFound = 'REWARD_NOT_FOUND';
    case RewardUnavailable = 'REWARD_UNAVAILABLE';
    case RouteNotFound = 'ROUTE_NOT_FOUND';
    case SubscriptionExpired = 'SUBSCRIPTION_EXPIRED';
    case Unauthenticated = 'UNAUTHENTICATED';
    case UnsupportedMediaType = 'UNSUPPORTED_MEDIA_TYPE';
    case ValidationError = 'VALIDATION_ERROR';
    case VendorContextMissing = 'VENDOR_CONTEXT_MISSING';
    case VendorContextRequired = 'VENDOR_CONTEXT_REQUIRED';
    case VendorDeactivated = 'VENDOR_DEACTIVATED';
    case VendorInactive = 'VENDOR_INACTIVE';
    case VendorPending = 'VENDOR_PENDING';
    case VendorSuspended = 'VENDOR_SUSPENDED';
    case VerificationFailed = 'VERIFICATION_FAILED';
    case VoucherAlreadyUsed = 'VOUCHER_ALREADY_USED';
    case VoucherExpired = 'VOUCHER_EXPIRED';
    case VoucherGroupRequired = 'VOUCHER_GROUP_REQUIRED';
    case VoucherNotFound = 'VOUCHER_NOT_FOUND';
    case WalletNotFound = 'WALLET_NOT_FOUND';

    public function status(): int
    {
        return match ($this) {
            self::AppleWalletUnavailable => 503,
            self::BatchTooLarge => 422,
            self::BranchInactive => 422,
            self::BranchNotFound => 422,
            self::BranchRequired => 422,
            self::CardSendThrottled => 429,
            self::ClientLimitReached => 422,
            self::ClientNotPartnerMade => 403,
            self::CodeAlreadyUsed => 422,
            self::CodeCancelled => 422,
            self::CodeExpired => 422,
            self::ConnectionExpired => 422,
            self::ConnectionNotFound => 404,
            self::CustomerAlreadyLinked => 409,
            self::CustomerDeactivated => 422,
            self::CustomerEmailSuppressed => 422,
            self::CustomerHasNoEmail => 422,
            self::CustomerNotFound => 404,
            self::ExternalIdDuplicate => 409,
            self::ExternalIdNotFound => 404,
            self::FeatureNotEnabled => 403,
            self::Forbidden => 403,
            self::GiftCardAlreadyLoaded => 422,
            self::GiftCardAmountLeftTooLow => 422,
            self::GiftCardAmountOutOfBounds => 422,
            self::GiftCardCancelled => 422,
            self::GiftCardEnded => 422,
            self::GiftCardNotFound => 404,
            self::GiftCardRedeemUndone => 422,
            self::GiftCardRedeemUndoNotAllowed => 422,
            self::GiftCardUndoNotAllowed => 422,
            self::IdempotencyKeyConflict => 422,
            self::IdentifierDuplicate => 409,
            self::InsufficientBalance => 422,
            self::InternalError => 500,
            self::InvalidClient => 401,
            self::InvalidClientSecret => 401,
            self::InvalidJson => 400,
            self::LoyaltyCardLimitReached => 422,
            self::LoyaltyCardNotFound => 422,
            self::MarketingConsentUnderAge => 422,
            self::MethodNotAllowed => 405,
            self::NoWallet => 422,
            self::OutOfStock => 422,
            self::PlanLimitExceeded => 429,
            self::ProductExternalIdDuplicate => 409,
            self::ProductNotFound => 404,
            self::RateLimited => 429,
            self::RedemptionLimitReached => 422,
            self::RedemptionNotFound => 404,
            self::RewardNotFound => 404,
            self::RewardUnavailable => 422,
            self::RouteNotFound => 404,
            self::SubscriptionExpired => 403,
            self::Unauthenticated => 401,
            self::UnsupportedMediaType => 415,
            self::ValidationError => 422,
            self::VendorContextMissing => 500,
            self::VendorContextRequired => 400,
            self::VendorDeactivated => 403,
            self::VendorInactive => 403,
            self::VendorPending => 403,
            self::VendorSuspended => 403,
            self::VerificationFailed => 422,
            self::VoucherAlreadyUsed => 422,
            self::VoucherExpired => 422,
            self::VoucherGroupRequired => 422,
            self::VoucherNotFound => 404,
            self::WalletNotFound => 404,
        };
    }

    public static function tryFromString(?string $code): ?self
    {
        return $code === null ? null : self::tryFrom($code);
    }
}
