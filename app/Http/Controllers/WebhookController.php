<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessWebhookEvent;
use App\Models\WebhookEvent;
use App\Models\WhatsappInstance;
use App\Services\WebhookProcessor;
use App\Services\WhatsApp\WaAPIProvider;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class WebhookController extends Controller
{
    /** WaAPI documents no signature; it recommends a secret token in the URL matched against the instance ID. */
    public function __invoke(Request $request, WhatsappInstance $instance, string $token, WebhookProcessor $processor): JsonResponse
    {
        abort_unless(hash_equals($instance->webhookToken(), $token), 401);
        abort_unless((string) $request->input('instanceId') === $instance->provider_instance_id, 401);

        $event = $request->input('event');
        if (! is_string($event) || ! in_array($event, WaAPIProvider::WEBHOOK_EVENTS, true)) {
            return response()->json(['status' => 'ignored']);
        }

        $payload = $processor->reduce($event, (array) $request->input('data', []), $instance->company_id);
        $record = WebhookEvent::query()->createOrFirst(
            ['dedupe_key' => $processor->dedupeKey($instance, $event, $payload)],
            ['whatsapp_instance_id' => $instance->id, 'event' => $event, 'payload' => $payload],
        );

        if ($record->wasRecentlyCreated) {
            ProcessWebhookEvent::dispatch($record->id);
        }

        return response()->json(['status' => $record->wasRecentlyCreated ? 'accepted' : 'duplicate']);
    }
}
