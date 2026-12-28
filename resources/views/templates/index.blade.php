@extends('layouts.app')
@section('title', 'Templates')
@section('content')
<x-page-header title="Message templates" text="Write a message once, then reuse it in campaigns. Contact details are filled automatically.">
    @can('create')<button type="button" class="btn btn-primary" id="addTemplate"><i class="fa-solid fa-plus"></i>New template</button>@endcan
</x-page-header>
<section class="panel" id="templates" data-edit="{{ (int) auth()->user()->can('edit') }}" data-delete="{{ (int) auth()->user()->can('delete') }}"><table class="table" id="templatesTable"><thead><tr><th>Template</th><th>Message</th><th>Category</th><th>Status</th><th>Created</th><th></th></tr></thead></table></section>
<x-modal id="templateModal" title="New template" :action="route('templates.store')" table="#templatesTable" size="modal-xl" submit="Save template">
    <div class="row g-4">
        <div class="col-lg-7"><div class="field-grid">
            <x-field label="Template name" for="templateName" required help="Use a name your team will recognize, such as Eid offer."><input class="form-control" id="templateName" name="name" maxlength="150"></x-field>
            <x-field label="Message purpose" for="templateCategory"><input class="form-control" id="templateCategory" name="category" list="templatePurposes" maxlength="60" placeholder="Choose or type"><datalist id="templatePurposes"><option value="Promotion"><option value="Reminder"><option value="Update"><option value="Customer service"></datalist></x-field>
            <x-field label="WhatsApp message" for="templateBody" required class="full" help="Write exactly what the customer should receive."><textarea class="form-control" id="templateBody" name="body" rows="9" maxlength="4096" placeholder="Hello @{{name}}, ..."></textarea><div class="d-flex justify-content-between form-text"><span id="templateVariables"></span><span class="num" id="templateLength">0 / 4096</span></div></x-field>
            <div class="full template-variables"><div class="form-label">Personalize the message</div><p class="form-text">Click a contact detail to insert it where the cursor is placed.</p><div class="d-flex flex-wrap gap-1">@foreach ($fields as $field)<button type="button" class="chip insert-variable" data-name="{{ $field }}">{{ ucfirst(str_replace('_', ' ', $field)) }}</button>@endforeach</div></div>
            <x-field label="Image upload" for="templateMediaUpload" class="full" help="Optional. Upload a JPG, PNG or WebP image up to 10 MB. The message becomes its caption."><input class="form-control" id="templateMediaUpload" name="media_upload" type="file" accept="image/jpeg,image/png,image/webp"></x-field>
            <div class="full text-center small-text muted">or</div>
            <x-field label="Public media link" for="templateMedia" class="full" help="Alternatively, provide a public HTTPS link to an image, video or document."><input class="form-control" id="templateMedia" name="media_url" type="url"></x-field>
            <label class="form-check full" id="removeMediaBox" hidden><input class="form-check-input" id="removeMedia" name="remove_media" type="checkbox" value="1"><span class="form-check-label">Remove the current image or media link</span></label>
            <x-field label="Description" for="templateDescription"><input class="form-control" id="templateDescription" name="description" maxlength="250"></x-field>
            <x-field label="Status" for="templateActive"><select class="form-select" id="templateActive" name="is_active"><option value="1">Active</option><option value="0">Inactive</option></select></x-field>
        </div></div>
        <div class="col-lg-5"><div class="form-label">Preview with sample data</div><div class="bubble" id="templatePreview"></div><div class="note warn mt-3" id="templateWarning" hidden><i class="fa-solid fa-triangle-exclamation"></i><div></div></div></div>
    </div>
</x-modal>
@endsection
@push('scripts')<script src="{{ asset('js/templates.js') }}"></script>@endpush
