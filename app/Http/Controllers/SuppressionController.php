<?php

namespace App\Http\Controllers;

use App\Models\ContactSuppression;
use App\Services\ActivityLogger;
use App\Services\ConsentService;
use App\Services\SettingsService;
use App\Support\DataTable;
use App\Support\Format;
use App\Support\PhoneNumber;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class SuppressionController extends Controller
{
    public function index(Request $request): View|JsonResponse
    {
        if (! $request->expectsJson()) {
            return view('suppressions.index');
        }

        $searchable = ['reason', 'source', ...($request->user()->can('view full phone numbers') ? ['phone'] : [])];

        return DataTable::respond($request, ContactSuppression::query()->with('creator:id,name'), $searchable, ['source' => 'source', 'created' => 'created_at'], fn (ContactSuppression $suppression) => [
            'id' => $suppression->id, 'route_id' => $suppression->getRouteKey(),
            'phone' => Format::phone($suppression->phone),
            'reason' => $suppression->reason,
            'source' => $suppression->source,
            'creator' => $suppression->creator?->name ?? 'System',
            'created' => Format::dateTime($suppression->created_at),
        ]);
    }

    public function store(Request $request, ConsentService $consents, SettingsService $settings, ActivityLogger $activity): JsonResponse
    {
        Gate::authorize('create');
        $data = $request->validate(['phone' => ['required', 'string', 'max:30'], 'reason' => ['nullable', 'string', 'max:250']]);
        $phone = PhoneNumber::normalize($data['phone'], (string) $settings->get('default_country_code'));
        if (! $phone) {
            throw ValidationException::withMessages(['phone' => 'Enter a valid phone number.']);
        }
        $consents->suppress($phone, 'manual', $data['reason'] ?? null, $request->user());
        $activity->log('number unsubscribed', 'contacts', 'Added '.PhoneNumber::mask($phone).' to the unsubscribe list.');

        return $this->success('The number will not receive any campaign.', status: 201);
    }

    public function destroy(ContactSuppression $suppression, ActivityLogger $activity): JsonResponse
    {
        Gate::authorize('delete');
        $suppression->delete();
        $activity->log('number unsuppressed', 'contacts', 'Removed '.PhoneNumber::mask($suppression->phone).' from the unsubscribe list.');

        return $this->success('Removed from the list. The contact still needs to opt in again before marketing messages.');
    }
}
