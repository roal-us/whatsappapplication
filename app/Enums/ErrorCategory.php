<?php

namespace App\Enums;

enum ErrorCategory: string
{
    case AuthenticationFailure = 'authentication_failure';
    case InvalidApiKey = 'invalid_api_key';
    case ApiUnavailable = 'api_unavailable';
    case ConnectionFailure = 'connection_failure';
    case InstanceNotReady = 'instance_not_ready';
    case Timeout = 'timeout';
    case RateLimit = 'rate_limit';
    case InvalidRecipient = 'invalid_recipient';
    case RecipientRestriction = 'recipient_restriction';
    case AccountRestriction = 'account_restriction';
    case SendError = 'send_error';
    case PermanentProviderError = 'permanent_provider_error';
    case UnknownDeliveryOutcome = 'unknown_delivery_outcome';
    case RecipientOptedOut = 'recipient_opted_out';

    public function label(): string
    {
        return ucfirst(str_replace('_', ' ', $this->value));
    }

    /** The account or its credentials are unusable, so every further send would fail too. */
    public function stopsCampaign(): bool
    {
        return in_array($this, [self::AuthenticationFailure, self::InvalidApiKey, self::InstanceNotReady, self::AccountRestriction, self::RecipientRestriction], true);
    }

    /** @return list<string> Categories where the provider confirmed that nothing reached the recipient. */
    public static function manuallyRetryable(): array
    {
        return array_column([self::AuthenticationFailure, self::InvalidApiKey, self::ConnectionFailure, self::InstanceNotReady, self::RateLimit, self::AccountRestriction, self::SendError], 'value');
    }
}
