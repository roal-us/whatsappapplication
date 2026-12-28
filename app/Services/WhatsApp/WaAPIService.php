<?php

namespace App\Services\WhatsApp;

use App\Enums\ErrorCategory;
use App\Exceptions\ProviderException;
use App\Models\ApiRequestLog;
use App\Models\Connector;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;

/**
 * All HTTP traffic to WaAPI (https://waapi.readme.io). Turns every documented failure into a
 * ProviderException and logs each call without credentials, recipients or message content.
 */
class WaAPIService
{
    /** cURL errors raised before any request byte was sent: resolve, connect and TLS handshake failures. */
    private const NEVER_SENT_CURL_ERRORS = [5, 6, 7, 35, 60];

    public function __construct(private Connector $connector) {}

    /**
     * @param  array<string, mixed>  $payload
     * @return array<string, mixed>
     */
    public function request(string $method, string $path, array $payload = [], ?string $instanceId = null, ?int $messageId = null): array
    {
        $key = $this->connector->resolvedApiKey();

        if (! $key) {
            throw new ProviderException(ErrorCategory::AuthenticationFailure, 'No API key is configured for this connector.');
        }

        $started = hrtime(true);
        $response = null;
        $failure = null;

        try {
            $client = Http::baseUrl($this->connector->resolvedBaseUrl())->withToken($key)->acceptJson()->asJson()
                ->withoutRedirecting()->connectTimeout(10)->timeout($messageId ? 45 : 20);
            $response = $method === 'GET' ? $client->get($path) : $client->send($method, $path, $payload === [] ? [] : ['json' => $payload]);
            $failure = $this->failureFrom($response);
        } catch (ConnectionException $exception) {
            $failure = $this->connectionFailure($exception);
        }

        ApiRequestLog::create([
            'connector_id' => $this->connector->id,
            'provider_instance_id' => $instanceId,
            'campaign_message_id' => $messageId,
            'method' => $method,
            'endpoint' => $path,
            'http_status' => $response?->status(),
            'outcome' => $failure?->category->value ?? 'success',
            'message' => $failure ? Str::limit($failure->getMessage(), 450) : null,
            'duration_ms' => (int) ((hrtime(true) - $started) / 1_000_000),
        ]);

        if ($failure) {
            throw $failure;
        }

        return (array) $response->json();
    }

    /** `client/action/*` calls answer HTTP 200 even when refused; `data.status` is the authoritative field. */
    public function action(string $instanceId, string $action, array $payload = [], ?int $messageId = null): array
    {
        $json = $this->request('POST', "/instances/{$instanceId}/client/action/{$action}", $payload, $instanceId, $messageId);

        if (($json['status'] ?? null) === 'error' || ($json['data']['status'] ?? null) === 'error') {
            $error = $json['data'] ?? $json;
            $message = trim(($error['message'] ?? 'The provider refused the request.').' '.($error['explanation'] ?? ''));

            if (isset($error['retryAfter'])) {
                throw new ProviderException(ErrorCategory::RateLimit, $message, 200, (int) $error['retryAfter']);
            }

            throw new ProviderException($this->refusalCategory($message), $message, 200);
        }

        return (array) ($json['data']['data'] ?? []);
    }

    private function failureFrom(Response $response): ?ProviderException
    {
        if ($response->successful()) {
            return null;
        }

        $status = $response->status();
        $message = Str::limit((string) ($response->json('message') ?: "WaAPI answered with HTTP {$status}."), 450);

        return match (true) {
            $status === 401 => new ProviderException(ErrorCategory::InvalidApiKey, 'WaAPI rejected the API key.', $status),
            $status === 403 => new ProviderException(ErrorCategory::AccountRestriction, 'WaAPI denied access: the token lacks permission or the account is blocked.', $status),
            $status === 404 => new ProviderException(ErrorCategory::InstanceNotReady, 'The instance does not exist or does not belong to this API key.', $status),
            $status === 409 => new ProviderException(ErrorCategory::InstanceNotReady, $response->json('message') ?: 'The WhatsApp instance is not ready.', $status),
            $status === 422 => new ProviderException($this->refusalCategory($message), $message, $status),
            $status === 429 => new ProviderException(ErrorCategory::RateLimit, $message, $status, max(1, (int) ($response->json('retryAfter') ?: $response->header('Retry-After') ?: 60))),
            $status >= 500 => new ProviderException(ErrorCategory::ApiUnavailable, $message, $status, outcomeUnknown: true),
            default => new ProviderException(ErrorCategory::PermanentProviderError, $message, $status),
        };
    }

    /** The documentation says the message text tells an unregistered number apart from a reach-out restriction. */
    private function refusalCategory(string $message): ErrorCategory
    {
        $message = Str::lower($message);

        return match (true) {
            Str::contains($message, ['reach-out', 'reach out', 'reachout', 'restrict']) => ErrorCategory::RecipientRestriction,
            Str::contains($message, ['not registered', 'unregistered', 'registered', 'chatid']) => ErrorCategory::InvalidRecipient,
            default => ErrorCategory::PermanentProviderError,
        };
    }

    private function connectionFailure(ConnectionException $exception): ProviderException
    {
        preg_match('/cURL error (\d+)/', $exception->getMessage(), $match);
        $code = (int) ($match[1] ?? 0);

        if (in_array($code, self::NEVER_SENT_CURL_ERRORS, true)) {
            return new ProviderException(ErrorCategory::ConnectionFailure, 'Could not connect to the WaAPI server.', previous: $exception);
        }

        return new ProviderException(ErrorCategory::Timeout, 'The connection to WaAPI was lost before it answered.', outcomeUnknown: true, previous: $exception);
    }
}
