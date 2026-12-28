@extends('layouts.app')
@section('title', $campaign->exists ? 'Edit campaign' : 'New campaign')
@section('content')
@php($options = $campaign->sending_options ?? [])
<x-page-header :title="$campaign->exists ? 'Edit '.$campaign->name : 'Create campaign'" text="Choose who receives the message, what they receive, and when to send it. Everything is on this page." />

<form id="campaignForm" method="POST" action="{{ $campaign->exists ? route('campaigns.update', $campaign) : route('campaigns.store') }}" data-ajax>
    @csrf
    @if ($campaign->exists) @method('PUT') @endif
    <input type="hidden" name="type" value="service">

    <div class="campaign-layout">
        <div>
            <section class="panel">
                <div class="panel-head"><div><h2>Campaign details</h2><p>Give the campaign a name and choose the sender and audience.</p></div></div>
                <div class="panel-body field-grid">
                    <x-field label="Campaign name" for="name" required class="full"><input class="form-control" id="name" name="name" maxlength="150" value="{{ $campaign->name }}" placeholder="Example: Weekend offer"></x-field>
                    <x-field label="Send from" for="whatsapp_instance_id" required>
                        <select class="form-select" id="whatsapp_instance_id" name="whatsapp_instance_id">
                            <option value="">Select WhatsApp number</option>
                            @foreach ($instances as $instance)
                                <option value="{{ $instance->id }}" @selected(($campaign->exists ? $campaign->whatsapp_instance_id : $defaultInstance) == $instance->id)>{{ $instance->name }} — {{ $instance->status->isConnected() ? 'Connected' : 'Not connected' }}</option>
                            @endforeach
                        </select>
                    </x-field>
                    <x-field label="Send to" for="contact_pool_id" required>
                        <select class="form-select" id="contact_pool_id" name="contact_pool_id">
                            <option value="">Select contact list</option>
                            @foreach ($pools as $pool)<option value="{{ $pool->id }}" @selected($campaign->contact_pool_id === $pool->id)>{{ $pool->name }} — {{ number_format($pool->contacts_count) }} contacts</option>@endforeach
                        </select>
                    </x-field>
                    <x-field label="Audience" for="audience_mode" required class="full">
                        <div class="d-flex gap-4"><label class="form-check"><input class="form-check-input" type="radio" name="audience_mode" value="pool" @checked(($campaign->audience_mode ?? 'pool') === 'pool')><span class="form-check-label">Entire contact pool</span></label><label class="form-check"><input class="form-check-input" type="radio" name="audience_mode" value="selected" @checked(($campaign->audience_mode ?? '') === 'selected')><span class="form-check-label">Selected contacts only</span></label></div>
                    </x-field>
                    <x-field label="Select contacts" for="contact_ids" class="full" help="Choose one or more contacts from the selected pool."><select class="form-select" id="contact_ids" name="contact_ids[]" multiple size="7">@foreach($contacts as $contact)<option value="{{ $contact->id }}" data-pool="{{ $contact->contact_pool_id }}" @selected(in_array($contact->id, $selectedContacts))>{{ $contact->name ?: 'Unnamed' }} — {{ \App\Support\Format::phone($contact->phone) }}</option>@endforeach</select></x-field>
                    <x-field label="Message template" for="message_template_id" required class="full">
                        <select class="form-select" id="message_template_id" name="message_template_id">
                            <option value="">Select message template</option>
                            @foreach ($templates as $template)<option value="{{ $template->id }}" data-body="{{ $template->body }}" @selected($campaign->message_template_id === $template->id)>{{ $template->name }}</option>@endforeach
                        </select>
                    </x-field>
                    <div class="full">
                        <div class="bubble" id="templateText" hidden></div>
                        <div class="mt-3" id="variablesBox" hidden data-values="{{ json_encode($campaign->variables ?? (object) []) }}">
                            <div class="form-label">Template values</div>
                            <p class="form-text">Only complete these when the value is the same for every recipient.</p>
                            <div class="field-grid" id="variableFields"></div>
                        </div>
                    </div>
                </div>
            </section>

            <section class="panel">
                <div class="panel-head"><div><h2>When to send</h2><p>Leave the schedule empty to start the campaign manually.</p></div></div>
                <div class="panel-body field-grid">
                    <x-field label="Schedule date and time" for="scheduled_at" :help="'Time zone: '.$timezone" class="full"><input class="form-control" id="scheduled_at" name="scheduled_at" type="datetime-local" value="{{ \App\Support\Format::forInput($campaign->scheduled_at) }}"></x-field>
                </div>
            </section>

            <details class="panel campaign-options">
                <summary><span><strong>Optional settings</strong><small>Assignment, sending speed and processing hours</small></span><i class="fa-solid fa-chevron-down"></i></summary>
                <div class="panel-body field-grid">
                    <x-field label="Description" for="description" class="full"><textarea class="form-control" id="description" name="description" rows="2">{{ $campaign->description }}</textarea></x-field>
                    <x-field label="Assigned team members" for="assignees" class="full" help="Optional. Operators only see campaigns assigned to them."><select class="form-select" id="assignees" name="assignees[]" multiple size="4">@foreach ($users as $person)<option value="{{ $person->id }}" @selected(in_array($person->id, $assigned))>{{ $person->name }}</option>@endforeach</select></x-field>
                    <x-field label="Seconds between messages" for="min_interval" :help="'Minimum: '.$minInterval.' seconds'"><input class="form-control" id="min_interval" name="min_interval" type="number" min="{{ $minInterval }}" max="3600" value="{{ $options['min_interval'] ?? '' }}" placeholder="{{ $minInterval }}"></x-field>
                    <x-field label="Queue priority" for="priority"><select class="form-select" id="priority" name="priority"><option value="normal">Normal</option><option value="high" @selected(($options['priority'] ?? '') === 'high')>High</option></select></x-field>
                    <x-field label="Send from" for="window_start"><input class="form-control" id="window_start" name="window_start" type="time" value="{{ $options['window_start'] ?? '' }}"></x-field>
                    <x-field label="Send until" for="window_end"><input class="form-control" id="window_end" name="window_end" type="time" value="{{ $options['window_end'] ?? '' }}"></x-field>
                    <label class="form-check full"><input class="form-check-input" type="checkbox" name="exclude_missing" value="1" @checked($campaign->exclude_missing)><span class="form-check-label">Skip contacts whose template information is missing</span></label>
                </div>
            </details>
        </div>

        <aside class="campaign-preview">
            <section class="panel">
                <div class="panel-head"><div><h2>Campaign check</h2><p>Updates when your selections change.</p></div><button type="button" class="btn btn-sm btn-default" id="refreshPreview"><i class="fa-solid fa-rotate"></i>Refresh</button></div>
                <div class="panel-body" id="campaignCheck"><div class="empty"><i class="fa-regular fa-circle-check"></i>Select a contact list and template to check the campaign.</div></div>
            </section>
            <section class="panel">
                <div class="panel-head"><h2>Message preview</h2></div>
                <div class="panel-body" id="messagePreview"><div class="empty">Choose a template to preview the message.</div></div>
            </section>
        </aside>
    </div>

    <div class="campaign-savebar">
        <div><strong>Ready to continue?</strong><span>Saving creates a draft. Nothing is sent until you start it.</span></div>
        <a class="btn btn-default" href="{{ route('campaigns.index') }}">Cancel</a>
        <button type="submit" class="btn btn-primary"><i class="fa-solid fa-check"></i>Save campaign</button>
    </div>
</form>
@endsection
@push('scripts')<script src="{{ asset('js/campaign-actions.js') }}"></script><script src="{{ asset('js/campaign-form.js') }}?v={{ filemtime(public_path('js/campaign-form.js')) }}"></script>@endpush
