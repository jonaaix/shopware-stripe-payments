<?php declare(strict_types=1);

namespace Aaix\StripePayments\Rule;

enum DeclineReason: string
{
    case InsufficientFunds = 'insufficient_funds';
    case Expired = 'expired';
    case WrongDetails = 'wrong_details';
    case NotAuthenticated = 'not_authenticated';
    case LimitExceeded = 'limit_exceeded';
    case NotSupported = 'not_supported';
    case Suspicious = 'suspicious';
    case NotCompleted = 'not_completed';
    case Other = 'other';

    public static function of(?string $failureReason): ?self
    {
        return match ($failureReason) {
            null => null,
            'insufficient_funds' => self::InsufficientFunds,
            'expired_card' => self::Expired,
            'incorrect_number', 'invalid_number', 'incorrect_cvc', 'invalid_cvc', 'invalid_expiry_month', 'invalid_expiry_year',
            'incorrect_zip', 'incorrect_address', 'invalid_account', 'incorrect_pin', 'invalid_pin' => self::WrongDetails,
            'authentication_required', 'payment_intent_authentication_failure', 'offline_pin_required', 'online_or_offline_pin_required' => self::NotAuthenticated,
            'card_velocity_exceeded', 'withdrawal_count_limit_exceeded', 'pin_try_exceeded', 'invalid_amount' => self::LimitExceeded,
            'card_not_supported', 'currency_not_supported', 'transaction_not_allowed', 'service_not_allowed', 'not_permitted' => self::NotSupported,
            'fraudulent', 'stolen_card', 'lost_card', 'pickup_card', 'restricted_card', 'merchant_blacklist', 'security_violation' => self::Suspicious,
            'payment_method_customer_decline', 'payment_intent_payment_attempt_expired' => self::NotCompleted,
            default => self::Other,
        };
    }
}
