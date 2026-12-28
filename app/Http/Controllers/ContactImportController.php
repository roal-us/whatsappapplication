<?php

namespace App\Http\Controllers;

use App\Jobs\ProcessContactImport;
use App\Models\Contact;
use App\Models\ContactImport;
use App\Models\ContactPool;
use App\Services\ContactImportService;
use App\Support\DataTable;
use App\Support\Format;
use App\Support\Spreadsheet;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpFoundation\StreamedResponse;
use Throwable;

class ContactImportController extends Controller
{
    private const MAX_ROWS = 200_000;

    public function __construct(private ContactImportService $imports) {}

    public function index(Request $request, ContactPool $pool): JsonResponse
    {
        return DataTable::respond($request, ContactImport::query()->where('contact_pool_id', $pool->id)->where('status', '!=', 'uploaded'), ['original_name'], ['created' => 'created_at'], fn (ContactImport $import) => $this->present($import));
    }

    /** Download a ready-to-fill contact file with the exact supported headings. */
    public function template(Request $request, ContactPool $pool): StreamedResponse
    {
        Gate::authorize('import');
        $format = $request->input('format') === 'xlsx' ? 'xlsx' : 'csv';

        return Spreadsheet::download('contact-import-template', $format, ['Phone', 'Name', 'Email', 'City', 'Company', 'Category'], [
            ['0300 1234567', 'Ayesha Khan', 'ayesha@example.com', 'Lahore', 'Example Traders', 'Customer'],
            ['+92 321 7654321', 'Ali Raza', '', 'Karachi', '', 'Lead'],
        ]);
    }

    /** Step 1 and 2: store the file privately and return a preview with suggested column mapping. */
    public function store(Request $request, ContactPool $pool): JsonResponse
    {
        Gate::authorize('import');
        $request->validate(['file' => ['required', 'file', 'max:20480', 'extensions:csv,txt,xlsx', 'mimes:csv,txt,xlsx']]);
        $file = $request->file('file');
        $extension = strtolower($file->getClientOriginalExtension()) === 'xlsx' ? 'xlsx' : 'csv';
        $path = $file->storeAs('imports', $file->hashName().'.'.$extension, 'local');

        try {
            $inspection = $this->imports->inspect(Storage::disk('local')->path($path), $extension);
        } catch (Throwable $exception) {
            report($exception);
            $inspection = ['headers' => [], 'total' => 0];
        }

        $problem = match (true) {
            $inspection['headers'] === [] || $inspection['total'] === 0 => 'The file could not be read or contains no rows below the header.',
            count($inspection['headers']) > 60 => 'The file has more than 60 columns.',
            count($inspection['headers']) !== count(array_unique(array_map(fn (string $header) => mb_strtolower(trim($header)), $inspection['headers']))) => 'Column headings must be unique.',
            ! in_array('phone', array_map($this->imports->suggest(...), $inspection['headers']), true) => 'The file must contain a Phone, Mobile, WhatsApp Number, or Contact Number column.',
            $inspection['total'] > self::MAX_ROWS => 'The file has more than '.number_format(self::MAX_ROWS).' rows. Split it into smaller files.',
            default => null,
        };
        if ($problem) {
            Storage::disk('local')->delete($path);
            throw ValidationException::withMessages(['file' => $problem]);
        }

        $import = $pool->imports()->create([
            'original_name' => mb_substr($file->getClientOriginalName(), 0, 250), 'path' => $path, 'extension' => $extension, 'headers' => $inspection['headers'],
            'total_rows' => $inspection['total'], 'created_by' => $request->user()->id,
        ]);

        return $this->success('File uploaded.', [
            'id' => $import->id, 'route_id' => $import->getRouteKey(),
            'headers' => $inspection['headers'],
            'preview' => $inspection['preview'],
            'total' => $inspection['total'],
            'suggested' => array_map($this->imports->suggest(...), $inspection['headers']),
            'start_url' => route('imports.start', $import),
            'status_url' => route('imports.show', $import),
        ], 201);
    }

    /** Step 3: confirm the mapping and queue the import. */
    public function start(Request $request, ContactImport $import): JsonResponse
    {
        Gate::authorize('import');
        $targets = [...Contact::STANDARD_FIELDS, ...ContactImportService::CONSENT_TARGETS, 'custom', 'skip'];
        $data = $request->validate([
            'mapping' => ['required', 'array', 'size:'.count($import->headers)],
            'mapping.*' => ['required', Rule::in($targets)],
            'country_code' => ['required', 'regex:/^[1-9]\d{0,3}$/'],
            'consent_source' => ['nullable', 'string', 'max:250'],
        ]);
        $mapping = array_values($data['mapping']);
        $used = array_count_values(array_diff($mapping, ['custom', 'skip']));

        if (! isset($used['phone'])) {
            throw ValidationException::withMessages(['mapping' => 'Map one column to Phone.']);
        }
        if (max($used) > 1) {
            throw ValidationException::withMessages(['mapping' => 'Each field can only be mapped once: '.implode(', ', array_keys(array_filter($used, fn ($count) => $count > 1))).'.']);
        }

        $claimed = ContactImport::query()->whereKey($import->id)->where('status', 'uploaded')->update([
            'status' => 'processing', 'mapping' => json_encode($mapping), 'options' => json_encode(['country_code' => $data['country_code'], 'consent_source' => $data['consent_source'] ?? null]),
        ]);
        abort_unless($claimed === 1, 422, 'This import was already started.');

        foreach ($mapping as $index => $target) {
            if ($target === 'custom') {
                $import->pool->customFields()->firstOrCreate(['key' => ContactImportService::customKey($import->headers[$index])], ['label' => $import->headers[$index]]);
            }
        }
        ProcessContactImport::dispatch($import->id);

        return $this->success('Import started.');
    }

    public function show(ContactImport $import): JsonResponse
    {
        return response()->json(['data' => $this->present($import)]);
    }

    public function rejected(ContactImport $import): StreamedResponse
    {
        Gate::authorize('import');
        $rows = (function () use ($import) {
            foreach ($import->errors()->lazyById(1000) as $error) {
                yield [$error->row_number, $error->type, $error->message, ...array_pad($error->row_data, count($import->headers), '')];
            }
        })();

        return Spreadsheet::download("import-{$import->id}-rejected", 'csv', ['Row', 'Type', 'Reason', ...$import->headers], $rows);
    }

    /** @return array<string, mixed> */
    private function present(ContactImport $import): array
    {
        $rejected = $import->duplicate_rows + $import->invalid_rows;

        return [
            ...$import->only(['id', 'original_name', 'status', 'total_rows', 'processed_rows', 'imported_rows', 'duplicate_rows', 'invalid_rows', 'consented_rows', 'error_message']), 'route_id' => $import->getRouteKey(),
            'percent' => Format::percent($import->processed_rows, $import->total_rows),
            'created' => Format::dateTime($import->created_at),
            'rejected_url' => $rejected > 0 ? route('imports.rejected', $import) : null,
        ];
    }
}
