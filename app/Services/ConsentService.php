<?php

namespace App\Services;

use App\Enums\ConsentStatus;
use App\Models\Contact;
use App\Models\ContactSuppression;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\DB;

class ConsentService
{
    public function record(Contact $contact, ConsentStatus $status, ?string $source, ?CarbonInterface $at = null, ?User $user = null): void
    {
        DB::transaction(function () use ($contact, $status, $source, $at, $user): void {
            $contact->consents()->create(['status' => $status, 'source' => $source, 'consented_at' => $at ?? now(), 'recorded_by' => $user?->id]);
            $contact->update(['consent_status' => $status]);
        });
    }

    /** Unsubscribe a number everywhere: it applies to every pool, present and future. */
    public function suppress(string $phone, string $source, ?string $reason = null, ?User $user = null, ?int $companyId = null): void
    {
        $companyId ??= $user?->activeCompanyId();
        DB::transaction(function () use ($phone, $source, $reason, $user, $companyId): void {
            ContactSuppression::firstOrCreate(['company_id' => $companyId, 'phone' => $phone], ['source' => $source, 'reason' => $reason, 'created_by' => $user?->id]);
            Contact::query()->where('phone', $phone)->where('consent_status', '!=', ConsentStatus::OptedOut)->get()
                ->each(fn (Contact $contact) => $this->record($contact, ConsentStatus::OptedOut, $source, user: $user));
        });
    }
}
