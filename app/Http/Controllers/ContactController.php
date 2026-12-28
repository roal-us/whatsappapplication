<?php

namespace App\Http\Controllers;

use App\Enums\ConsentStatus;
use App\Models\Contact;
use App\Models\ContactPool;
use App\Models\ContactSuppression;
use App\Services\ActivityLogger;
use App\Services\ContactImportService;
use App\Services\SettingsService;
use App\Support\DataTable;
use App\Support\Format;
use App\Support\PhoneNumber;
use App\Support\Spreadsheet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ContactController extends Controller
{
    private const BULK_LIMIT = 500;

    public function __construct(private SettingsService $settings, private ActivityLogger $activity) {}

    public function index(Request $request, ContactPool $pool): JsonResponse
    {
        $query = Contact::query()->where('contact_pool_id', $pool->id)
            ->addSelect(['is_suppressed' => ContactSuppression::query()->selectRaw('count(*)')->whereColumn('contact_suppressions.phone', 'contacts.phone')])
            ->when($request->input('consent') === 'suppressed', fn ($query) => $query->whereIn('phone', ContactSuppression::query()->select('phone')))
            ->when(ConsentStatus::tryFrom((string) $request->input('consent')), fn ($query, $status) => $query->where('consent_status', $status));

        // Searching by number would let a user without access confirm full phone numbers.
        $searchable = ['name', 'email', 'city', 'company', 'category', ...($request->user()->can('view full phone numbers') ? ['phone'] : [])];

        return DataTable::respond($request, $query, $searchable, ['name' => 'name', 'city' => 'city', 'company' => 'company', 'category' => 'category', 'created' => 'created_at'], fn (Contact $contact) => [
            ...$contact->only(['id', 'name', 'email', 'city', 'company', 'category', 'custom_fields']), 'route_id' => $contact->getRouteKey(),
            'phone' => Format::phone($contact->phone),
            'created' => Format::dateTime($contact->created_at),
        ]);
    }

    public function store(Request $request, ContactPool $pool): JsonResponse
    {
        Gate::authorize('create');
        $data = $this->validated($request, $pool);
        $contact = DB::transaction(function () use ($data, $pool, $request): Contact {
            $contact = $pool->contacts()->create([...$data['contact'], 'created_by' => $request->user()->id]);

            return $contact;
        });
        $this->activity->log('contact created', 'contacts', "Added a contact to {$pool->name}.", $contact);

        return $this->success('Contact added.', ['id' => $contact->id, 'route_id' => $contact->getRouteKey()], 201);
    }

    public function show(ContactPool $pool, Contact $contact): JsonResponse
    {
        return response()->json(['data' => [
            ...$contact->only(['id', ...Contact::STANDARD_FIELDS, 'custom_fields']), 'route_id' => $contact->getRouteKey(),
            'phone' => Format::phone($contact->phone),
            'phone_editable' => auth()->user()->can('view full phone numbers'),
        ]]);
    }

    public function update(Request $request, ContactPool $pool, Contact $contact): JsonResponse
    {
        Gate::authorize('edit');
        $data = $this->validated($request, $pool, $contact);
        DB::transaction(function () use ($contact, $data): void {
            $contact->update($data['contact']);
        });
        $this->activity->log('contact updated', 'contacts', "Updated a contact in {$pool->name}.", $contact, ['fields' => array_keys($contact->getChanges())]);

        return $this->success('Contact updated.');
    }

    public function destroy(ContactPool $pool, Contact $contact): JsonResponse
    {
        Gate::authorize('delete');
        $contact->delete();
        $this->activity->log('contact deleted', 'contacts', "Deleted a contact from {$pool->name}.", $contact);

        return $this->success('Contact deleted. Campaign history was kept.');
    }

    /** One contact per line: phone, optionally followed by a comma and a name. */
    public function storeBulk(Request $request, ContactPool $pool): JsonResponse
    {
        Gate::authorize('create');
        $data = $request->validate(['lines' => ['required', 'string', 'max:60000']]);
        $lines = array_values(array_filter(array_map(trim(...), preg_split('/\R/', $data['lines']))));
        if (count($lines) > self::BULK_LIMIT) {
            throw ValidationException::withMessages(['lines' => 'Enter at most '.self::BULK_LIMIT.' contacts. Use an import for larger lists.']);
        }

        $rows = [];
        $invalid = [];
        foreach ($lines as $line) {
            [$number, $name] = array_pad(explode(',', $line, 2), 2, null);
            $phone = PhoneNumber::normalize($number, (string) $this->settings->get('default_country_code'));
            $phone ? $rows[$phone] ??= ['company_id' => $pool->company_id, 'contact_pool_id' => $pool->id, 'phone' => $phone, 'name' => $name ? mb_substr(trim($name), 0, 250) : null, 'created_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()] : $invalid[] = mb_substr($line, 0, 60);
        }

        $added = $rows ? Contact::query()->insertOrIgnore(array_values($rows)) : 0;
        $this->activity->log('contacts added', 'contacts', "Added {$added} contacts to {$pool->name} by bulk entry.", $pool);

        return $this->success("{$added} added, ".(count($lines) - $added - count($invalid)).' duplicate, '.count($invalid).' invalid.', ['added' => $added, 'invalid' => array_slice($invalid, 0, 20)]);
    }

    public function destroyBulk(Request $request, ContactPool $pool): JsonResponse
    {
        Gate::authorize('delete');
        $data = $request->validate(['ids' => ['required', 'array', 'max:500'], 'ids.*' => ['integer']]);
        $count = $pool->contacts()->whereKey($data['ids'])->delete();
        $this->activity->log('contacts deleted', 'contacts', "Deleted {$count} contacts from {$pool->name}.", $pool);

        return $this->success("{$count} contact(s) deleted.");
    }

    public function export(Request $request, ContactPool $pool): StreamedResponse
    {
        Gate::authorize('export');
        $fields = $pool->customFields;
        $this->activity->log('contacts exported', 'contacts', "Exported contact pool {$pool->name}.", $pool);
        $rows = (function () use ($pool, $fields) {
            foreach (Contact::query()->where('contact_pool_id', $pool->id)->lazyById(1000) as $contact) {
                yield [$contact->name, ltrim(Format::phone($contact->phone), '+'), $contact->email, $contact->city, $contact->company, $contact->category, ...$fields->map(fn ($field) => $contact->custom_fields[$field->key] ?? '')];
            }
        })();

        return Spreadsheet::download(str($pool->name)->slug().'-contacts', $request->input('format') === 'xlsx' ? 'xlsx' : 'csv', ['Name', 'Phone', 'Email', 'City', 'Company', 'Category', ...$fields->pluck('label')], $rows);
    }

    /** @return array{contact: array<string, mixed>} */
    private function validated(Request $request, ContactPool $pool, ?Contact $contact = null): array
    {
        $keepsPhone = $contact && ! $request->user()->can('view full phone numbers');
        $data = $request->validate([
            ...collect(['name', 'city', 'company', 'category'])->mapWithKeys(fn ($field) => [$field => ['nullable', 'string', 'max:250']])->all(),
            'phone' => [$keepsPhone ? 'exclude' : 'required', 'string', 'max:30'],
            'email' => ['nullable', 'email', 'max:250'],
            'custom' => ['nullable', 'array', 'max:50'],
            'custom.*.label' => ['nullable', 'string', 'max:90'],
            'custom.*.value' => ['nullable', 'string', 'max:500'],
        ]);

        if (! $keepsPhone) {
            $phone = PhoneNumber::normalize($data['phone'], (string) $this->settings->get('default_country_code'));
            if (! $phone) {
                throw ValidationException::withMessages(['phone' => 'Enter a valid phone number, e.g. 0300 1234567 or +92 300 1234567.']);
            }
            if ($pool->contacts()->where('phone', $phone)->when($contact, fn ($query) => $query->whereKeyNot($contact->id))->exists()) {
                throw ValidationException::withMessages(['phone' => 'This number is already in the pool.']);
            }
            $data['phone'] = $phone;
        }

        $custom = [];
        foreach ($data['custom'] ?? [] as $field) {
            if (filled($field['label'] ?? null) && filled($field['value'] ?? null)) {
                $key = ContactImportService::customKey($field['label']);
                $pool->customFields()->firstOrCreate(['key' => $key], ['label' => $field['label']]);
                $custom[$key] = $field['value'];
            }
        }

        return [
            'contact' => [...collect($data)->only(Contact::STANDARD_FIELDS)->all(), 'custom_fields' => $custom ?: null],
        ];
    }
}
