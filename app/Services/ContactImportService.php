<?php

namespace App\Services;

use App\Enums\ConsentStatus;
use App\Models\Contact;
use App\Models\ContactConsent;
use App\Models\ContactImport;
use App\Models\ContactImportError;
use App\Support\PhoneNumber;
use App\Support\Spreadsheet;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Throwable;

class ContactImportService
{
    public const CHUNK = 500;

    /** Mapping targets besides the contact's own fields. */
    public const CONSENT_TARGETS = ['consent', 'consent_source', 'consent_date'];

    private const CONSENT_YES = ['yes', 'y', '1', 'true', 'opted in', 'opted_in', 'opt-in', 'optin', 'subscribed'];

    private const CONSENT_NO = ['no', 'n', '0', 'false', 'opted out', 'opted_out', 'opt-out', 'optout', 'unsubscribed'];

    public function __construct(private SettingsService $settings) {}

    /** @return array{headers: list<string>, preview: list<list<string>>, total: int} */
    public function inspect(ContactImport|string $path, string $extension): array
    {
        $headers = [];
        $preview = [];
        $total = 0;

        foreach (Spreadsheet::rows($path, $extension) as $number => $cells) {
            if ($number === 1) {
                $headers = array_map(fn (string $cell, int $index) => $cell !== '' ? Str::limit($cell, 90, '') : 'Column '.($index + 1), $cells, array_keys($cells));

                continue;
            }
            $total++;
            if (count($preview) < 8) {
                $preview[] = array_slice(array_pad($cells, count($headers), ''), 0, count($headers));
            }
        }

        return ['headers' => $headers, 'preview' => $preview, 'total' => $total];
    }

    /** Guess a sensible mapping from the column titles. */
    public function suggest(string $header): string
    {
        $key = Str::snake(Str::lower(trim($header)));

        return match (true) {
            in_array($key, ['phone', 'mobile', 'number', 'phone_number', 'mobile_number', 'whatsapp', 'whatsapp_number', 'contact_number', 'cell'], true) => 'phone',
            in_array($key, ['name', 'full_name', 'contact_name', 'customer_name'], true) => 'name',
            in_array($key, ['email', 'email_address', 'e_mail'], true) => 'email',
            in_array($key, ['reference', 'reference_number', 'ref', 'reference_no'], true) => 'reference',
            in_array($key, ['city', 'company', 'category', ...self::CONSENT_TARGETS], true) => $key,
            in_array($key, ['opt_in', 'marketing_consent', 'subscribed'], true) => 'consent',
            default => 'custom',
        };
    }

    /** Import the next chunk. Each chunk commits with its progress, so an interrupted import resumes without duplicates. */
    public function processNext(ContactImport $import, int $maxChunks): bool
    {
        $path = Storage::disk('local')->path($import->path);
        $skip = $import->processed_rows;
        $buffer = [];
        $chunks = 0;

        foreach (Spreadsheet::rows($path, $import->extension) as $number => $cells) {
            if ($number - 1 <= $skip) {
                continue;
            }
            $buffer[$number] = $cells;

            if (count($buffer) === self::CHUNK) {
                $this->importChunk($import, $buffer);
                $buffer = [];
                if (++$chunks >= $maxChunks) {
                    return true;
                }
            }
        }

        if ($buffer !== []) {
            $this->importChunk($import, $buffer);
        }

        return false;
    }

    /** @param array<int, list<string>> $rows */
    private function importChunk(ContactImport $import, array $rows): void
    {
        $countryCode = (string) ($import->options['country_code'] ?? $this->settings->get('default_country_code', $import->company_id));
        $contacts = [];
        $errors = [];

        foreach ($rows as $number => $cells) {
            $values = $this->mapRow($import, $cells);
            $phone = PhoneNumber::normalize($values['phone'] ?? null, $countryCode);

            if (! $phone) {
                $errors[$number] = ['invalid', 'The phone number is missing or invalid.', $cells];
            } elseif (isset($contacts[$phone])) {
                $errors[$number] = ['duplicate', "Duplicate of row {$contacts[$phone]['row']} in this file.", $cells];
            } elseif (! empty($values['email']) && ! filter_var($values['email'], FILTER_VALIDATE_EMAIL)) {
                $errors[$number] = ['invalid', 'The email address is invalid.', $cells];
            } else {
                $contacts[$phone] = ['row' => $number, 'cells' => $cells, 'values' => [...$values, 'phone' => $phone], 'consent' => $this->consentFrom($import, $values)];
            }
        }

        DB::transaction(function () use ($import, $rows, $contacts, $errors): void {
            $existing = Contact::query()->where('contact_pool_id', $import->contact_pool_id)->whereIn('phone', array_map(strval(...), array_keys($contacts)))->pluck('phone')->flip();
            foreach ($contacts as $phone => $contact) {
                if ($existing->has($phone)) {
                    $errors[$contact['row']] = ['duplicate', 'This number is already in the pool.', $contact['cells']];
                    unset($contacts[$phone]);
                }
            }

            $now = now();
            Contact::query()->insert(array_values(array_map(fn (array $contact) => [
                'company_id' => $import->company_id,
                'contact_pool_id' => $import->contact_pool_id,
                ...collect(Contact::STANDARD_FIELDS)->mapWithKeys(fn (string $field) => [$field => ($contact['values'][$field] ?? '') !== '' ? Str::limit($contact['values'][$field], 250, '') : null])->all(),
                'custom_fields' => $contact['values']['custom'] ? json_encode($contact['values']['custom']) : null,
                'consent_status' => $contact['consent']['status']->value,
                'created_by' => $import->created_by,
                'created_at' => $now,
                'updated_at' => $now,
            ], $contacts)));

            $recorded = array_filter($contacts, fn (array $contact) => $contact['consent']['status'] !== ConsentStatus::Unknown);
            if ($recorded !== []) {
                $ids = Contact::query()->where('contact_pool_id', $import->contact_pool_id)->whereIn('phone', array_map(strval(...), array_keys($recorded)))->pluck('id', 'phone');
                ContactConsent::query()->insert(array_values(array_map(fn (array $contact, $phone) => [
                    'contact_id' => $ids[$phone], 'status' => $contact['consent']['status']->value, 'source' => $contact['consent']['source'], 'consented_at' => $contact['consent']['at'],
                    'recorded_by' => $import->created_by, 'created_at' => $now, 'updated_at' => $now,
                ], $recorded, array_keys($recorded))));
            }

            ContactImportError::query()->insert(array_map(fn (array $error, int $row) => [
                'contact_import_id' => $import->id, 'row_number' => $row, 'type' => $error[0], 'message' => $error[1], 'row_data' => json_encode($error[2], JSON_INVALID_UTF8_SUBSTITUTE), 'created_at' => $now,
            ], $errors, array_keys($errors)));

            $types = array_count_values(array_column($errors, 0));
            $import->update([
                'processed_rows' => $import->processed_rows + count($rows),
                'imported_rows' => $import->imported_rows + count($contacts),
                'duplicate_rows' => $import->duplicate_rows + ($types['duplicate'] ?? 0),
                'invalid_rows' => $import->invalid_rows + ($types['invalid'] ?? 0),
                'consented_rows' => $import->consented_rows + count(array_filter($contacts, fn (array $contact) => $contact['consent']['status'] === ConsentStatus::OptedIn)),
            ]);
        });
    }

    /**
     * @param  list<string>  $cells
     * @return array<string, mixed>
     */
    private function mapRow(ContactImport $import, array $cells): array
    {
        $values = ['custom' => []];

        foreach ($import->mapping as $index => $target) {
            $value = mb_scrub($cells[$index] ?? '');
            if ($target === 'custom') {
                if ($value !== '') {
                    $values['custom'][self::customKey($import->headers[$index])] = Str::limit($value, 500, '');
                }
            } elseif ($target !== 'skip') {
                $values[$target] = $value;
            }
        }

        return $values;
    }

    public static function customKey(string $label): string
    {
        $key = Str::limit(Str::snake(Str::lower(preg_replace('/[^\pL\pN]+/u', ' ', Str::ascii($label)))), 60, '');

        return preg_match('/^[a-z_]/', $key) ? $key : 'field_'.$key;
    }

    /**
     * An import is never an opt-in by itself: consent needs an explicit "yes" in the row and a known source.
     *
     * @param  array<string, mixed>  $values
     * @return array{status: ConsentStatus, source: string|null, at: Carbon|null}
     */
    private function consentFrom(ContactImport $import, array $values): array
    {
        $answer = Str::lower($values['consent'] ?? '');
        $source = ($values['consent_source'] ?? '') ?: ($import->options['consent_source'] ?? null);

        $status = match (true) {
            in_array($answer, self::CONSENT_NO, true) => ConsentStatus::OptedOut,
            in_array($answer, self::CONSENT_YES, true) && $source => ConsentStatus::OptedIn,
            default => ConsentStatus::Unknown,
        };

        try {
            $at = ($values['consent_date'] ?? '') !== '' ? Carbon::parse($values['consent_date']) : null;
        } catch (Throwable) {
            $at = null;
        }

        return ['status' => $status, 'source' => $source ? Str::limit($source, 250, '') : null, 'at' => $at?->isFuture() ? null : $at];
    }
}
