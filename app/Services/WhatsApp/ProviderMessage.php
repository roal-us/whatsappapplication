<?php

namespace App\Services\WhatsApp;

use App\Enums\MessageStatus;
use Illuminate\Support\Str;

final readonly class ProviderMessage
{
    public function __construct(
        public ?string $id,
        public ?string $key,
        public ?int $ack,
        public ?string $body = null,
        public ?int $timestamp = null,
        public ?int $httpStatus = null,
        public ?string $failure = null,
    ) {}

    /** Only retain explicit error fields. A message body may contain private chat text. */
    public static function failureForAck(?int $ack, array ...$sources): ?string
    {
        if ($ack === null || $ack >= 0) {
            return null;
        }

        $reason = $code = null;
        foreach ($sources as $source) {
            foreach (['error.message', 'error.reason', 'error.description', 'errorMessage', 'error_message', 'failureReason', 'reason', 'explanation', 'error'] as $field) {
                $value = data_get($source, $field);
                if (is_string($value) && trim($value) !== '') {
                    $reason ??= trim($value);
                    break;
                }
            }
            $value = data_get($source, 'error.code') ?? $source['errorCode'] ?? $source['error_code'] ?? data_get($source, '_data.errorCode') ?? null;
            if (is_int($value) || (is_string($value) && trim($value) !== '')) {
                $code ??= $value;
            }
        }

        $reason ??= match ($code) {
            'UserReachedMaxMonthlyLimitForNewMessages' => 'This WhatsApp number reached its monthly limit for messaging new contacts. Wait for the limit to reset or use another number.',
            default => null,
        };
        $detail = ($code !== null ? "Code {$code}. " : '').($reason ?? 'WaAPI provided no further reason.');
        $detail = Str::squish(strip_tags($detail));
        $detail = preg_replace(['~https?://\S+~i', '~\b(?:bearer|token|api[_ -]?key|password)\s*[:= ]\s*\S+~i', '~\+?\d{7,}(?:@\S+)?~'], '[hidden]', $detail);

        return "WhatsApp send failed (ACK {$ack}). ".Str::limit($detail, 800);
    }

    /** WaAPI acknowledgement values: -1 error, 0 pending, 1 server, 2 device, 3 read, 4 played. */
    public static function statusForAck(?int $ack): ?MessageStatus
    {
        return match (true) {
            $ack === null => null,
            $ack < 0 => MessageStatus::Failed,
            $ack === 0 => MessageStatus::Accepted,
            $ack === 1 => MessageStatus::Sent,
            $ack === 2 => MessageStatus::Delivered,
            default => MessageStatus::Read,
        };
    }
}
