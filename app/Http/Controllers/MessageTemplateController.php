<?php

namespace App\Http\Controllers;

use App\Enums\CampaignStatus;
use App\Models\Campaign;
use App\Models\Contact;
use App\Models\MessageTemplate;
use App\Services\ActivityLogger;
use App\Services\AudienceEvaluator;
use App\Services\TemplateRenderer;
use App\Support\DataTable;
use App\Support\Format;
use Closure;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class MessageTemplateController extends Controller
{
    private const SAMPLE = ['name' => 'Ayesha Khan', 'phone' => '923001234567', 'email' => 'ayesha@example.com', 'city' => 'Lahore', 'company' => 'Khan Traders', 'category' => 'Retail', 'reference' => 'REF-1042', 'company_name' => 'Your Company'];

    public function __construct(private TemplateRenderer $renderer, private ActivityLogger $activity) {}

    public function index(Request $request): View|JsonResponse
    {
        if (! $request->expectsJson()) {
            return view('templates.index', ['fields' => array_keys(self::SAMPLE)]);
        }

        return DataTable::respond($request, MessageTemplate::query()->with('creator:id,name'), ['name', 'category', 'body'], ['name' => 'name', 'category' => 'category', 'created' => 'created_at'], fn (MessageTemplate $template) => [
            ...$template->only(['id', 'name', 'description', 'category', 'is_active']), 'route_id' => $template->getRouteKey(),
            'excerpt' => str($template->body)->squish()->limit(90)->toString(),
            'variables' => $this->renderer->variables($template->body),
            'creator' => $template->creator?->name,
            'created' => Format::dateTime($template->created_at),
        ]);
    }

    public function store(Request $request): JsonResponse
    {
        Gate::authorize('create');
        $template = MessageTemplate::create([...$this->validated($request), ...$this->mediaAttributes($request), 'created_by' => $request->user()->id]);
        $this->activity->log('template created', 'templates', "Created template {$template->name}.", $template);

        return $this->success('Template created.', ['id' => $template->id, 'route_id' => $template->getRouteKey()], 201);
    }

    public function show(MessageTemplate $template): JsonResponse
    {
        return response()->json(['data' => [...$template->only(['id', 'name', 'description', 'category', 'body', 'media_url', 'is_active']), 'route_id' => $template->getRouteKey(), 'variables' => $this->renderer->variables($template->body)]]);
    }

    public function update(Request $request, MessageTemplate $template): JsonResponse
    {
        Gate::authorize('edit');
        $template->update([...$this->validated($request), ...$this->mediaAttributes($request, $template)]);

        // Started campaigns keep their own copy; a validated draft has to be validated again.
        if ($template->wasChanged(['body', 'media_url', 'is_active'])) {
            $template->campaigns()->where('status', CampaignStatus::Validated)->update(['status' => CampaignStatus::Draft, 'validated_at' => null]);
        }
        $this->activity->logChanges('template updated', 'templates', "Updated template {$template->name}.", $template);

        return $this->success('Template updated.');
    }

    public function status(MessageTemplate $template): JsonResponse
    {
        Gate::authorize('edit');
        $template->update(['is_active' => ! $template->is_active]);
        $this->activity->logChanges('template updated', 'templates', "Changed status of template {$template->name}.", $template);

        return $this->success($template->is_active ? 'Template activated.' : 'Template deactivated.');
    }

    public function destroy(MessageTemplate $template): JsonResponse
    {
        Gate::authorize('delete');
        abort_if($template->campaigns()->whereIn('status', CampaignStatus::inUse())->exists(), 422, 'This template is used by an unfinished campaign.');
        $template->delete();
        $this->activity->log('template deleted', 'templates', "Deleted template {$template->name}.", $template);

        return $this->success('Template deleted. Campaign history was kept.');
    }

    /** Live preview with sample data, or with real contacts when a pool is given. */
    public function preview(Request $request, AudienceEvaluator $audience): JsonResponse
    {
        $data = $request->validate(['body' => ['nullable', 'string', 'max:4096'], 'contact_pool_id' => ['nullable', 'integer', Rule::exists('contact_pools', 'id')->whereNull('deleted_at')]]);
        $body = $data['body'] ?? '';
        $shared = $audience->sharedValues(new Campaign);
        $sample = $this->renderer->render($body, [...self::SAMPLE, ...$shared]);
        $contacts = isset($data['contact_pool_id'])
            ? Contact::query()->where('contact_pool_id', $data['contact_pool_id'])->orderBy('id')->limit(3)->get()->map(fn (Contact $contact) => ['name' => $contact->name, ...$this->renderer->render($body, [...$shared, ...$contact->templateValues()])])
            : [];

        return response()->json(['data' => [
            'characters' => mb_strlen($body),
            'variables' => $this->renderer->variables($body),
            'malformed' => $this->renderer->hasMalformedPlaceholder($body),
            'sample' => $sample,
            'contacts' => $contacts,
        ]]);
    }

    /** @return array<string, mixed> */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'description' => ['nullable', 'string', 'max:250'],
            'category' => ['nullable', 'string', 'max:60'],
            'body' => ['required', 'string', 'max:4096', function (string $attribute, mixed $value, Closure $fail): void {
                if ($this->renderer->hasMalformedPlaceholder((string) $value)) {
                    $fail('A placeholder is not written correctly. Use {{variable_name}} with letters, numbers and underscores.');
                }
            }],
            'media_url' => ['nullable', 'url:https', 'max:2048'],
            'media_upload' => ['nullable', 'image', 'mimes:jpg,jpeg,png,webp', 'max:10240'],
            'remove_media' => ['nullable', 'boolean'],
            'is_active' => ['required', 'boolean'],
        ], [
            'media_upload.uploaded' => 'The image could not be uploaded because the server temporary upload folder is unavailable. Please try again or use a public HTTPS media link.',
            'media_upload.image' => 'Choose a valid JPG, PNG or WebP image.',
            'media_upload.mimes' => 'The image must be a JPG, PNG or WebP file.',
            'media_upload.max' => 'The image must not be larger than 10 MB.',
        ]);

        return collect($data)->except(['media_upload', 'remove_media'])->all();
    }

    /** @return array{media_url: string|null, media_path: string|null} */
    private function mediaAttributes(Request $request, ?MessageTemplate $template = null): array
    {
        if ($request->hasFile('media_upload')) {
            $path = $request->file('media_upload')->store('message-media/'.($request->user()->activeCompanyId() ?? 'shared'), 'public');

            return ['media_url' => Storage::disk('public')->url($path), 'media_path' => $path];
        }

        if ($request->boolean('remove_media')) {
            return ['media_url' => null, 'media_path' => null];
        }

        $url = $request->input('media_url');

        if (filled($url)) {
            return ['media_url' => $url, 'media_path' => $url === $template?->media_url ? $template->media_path : null];
        }

        return ['media_url' => $template?->media_url, 'media_path' => $template?->media_path];
    }
}
