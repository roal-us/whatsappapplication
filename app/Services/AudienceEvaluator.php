<?php

namespace App\Services;

use App\Enums\ConsentStatus;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\ContactSuppression;
use Closure;
use Illuminate\Support\Collection;

/** Decides who may receive a campaign and why others are excluded. Used for previews and for the real launch. */
class AudienceEvaluator
{
    public const REASONS = [
        'unsubscribed' => 'Unsubscribed',
        'opted_out' => 'Opted out',
        'no_consent' => 'No marketing consent',
        'missing_variables' => 'Missing template data',
    ];

    public function __construct(private TemplateRenderer $renderer, private SettingsService $settings) {}

    /**
     * @param  (Closure(Collection<int, array{contact: Contact, reason: string|null, detail: string|null, text: string}>): void)|null  $onChunk
     * @return array{total: int, eligible: int, excluded: int, reasons: array<string, int>, missing: array<string, int>, samples: list<array{name: string|null, phone: string, contact_id: int, missing: list<string>}>}
     */
    public function evaluate(Campaign $campaign, ?Closure $onChunk = null): array
    {
        $report = ['total' => 0, 'eligible' => 0, 'excluded' => 0, 'reasons' => array_fill_keys(array_keys(self::REASONS), 0), 'missing' => [], 'samples' => []];
        $body = $campaign->messageBody();
        $shared = $this->sharedValues($campaign);

        $selectedIds = $campaign->relationLoaded('selectedContacts')
            ? $campaign->selectedContacts->pluck('id')
            : $campaign->selectedContacts()->pluck('contacts.id');
        Contact::query()->where('contact_pool_id', $campaign->contact_pool_id)
            ->when($campaign->audience_mode === 'selected', fn ($query) => $query->whereIn('id', $selectedIds))
            ->chunkById(1000, function (Collection $contacts) use (&$report, $campaign, $body, $shared, $onChunk): void {
                $suppressed = ContactSuppression::query()->whereIn('phone', $contacts->pluck('phone'))->pluck('phone')->flip();

                $results = $contacts->map(function (Contact $contact) use (&$report, $campaign, $body, $shared, $suppressed): array {
                    $rendered = $this->renderer->render($body, [...$shared, ...$contact->templateValues()]);
                    $reason = $this->exclusionReason($campaign, $contact, $suppressed->has($contact->phone));

                    if (! $reason && $rendered['missing']) {
                        $reason = 'missing_variables';
                        foreach ($rendered['missing'] as $variable) {
                            $report['missing'][$variable] = ($report['missing'][$variable] ?? 0) + 1;
                        }
                        if (count($report['samples']) < 20) {
                            $report['samples'][] = ['contact_id' => $contact->id, 'name' => $contact->name, 'phone' => $contact->phone, 'missing' => $rendered['missing']];
                        }
                    }

                    $report['total']++;
                    $reason ? $report['reasons'][$reason]++ : $report['eligible']++;

                    return ['contact' => $contact, 'reason' => $reason, 'detail' => $reason === 'missing_variables' ? implode(', ', $rendered['missing']) : null, 'text' => $rendered['text']];
                });

                if ($onChunk) {
                    $onChunk($results);
                }
            });

        $report['excluded'] = $report['total'] - $report['eligible'];

        return $report;
    }

    public function exclusionReason(Campaign $campaign, Contact $contact, bool $isSuppressed): ?string
    {
        return match (true) {
            $isSuppressed => 'unsubscribed',
            $contact->consent_status === ConsentStatus::OptedOut => 'opted_out',
            $campaign->requiresOptIn() && $contact->consent_status !== ConsentStatus::OptedIn => 'no_consent',
            default => null,
        };
    }

    /** @return array<string, string> Values that are the same for every recipient. */
    public function sharedValues(Campaign $campaign): array
    {
        return array_filter(['company_name' => $this->settings->get('company_name', $campaign->company_id), ...($campaign->variables ?? [])], fn ($value) => trim((string) $value) !== '');
    }
}
