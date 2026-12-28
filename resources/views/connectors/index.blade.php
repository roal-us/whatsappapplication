@extends('layouts.app')
@section('title', 'Connectors')
@section('content')
<x-page-header title="Connectors and instances" text="A connector holds the API access. Each instance is one WhatsApp number linked through it.">
    @can('manage connectors')<button type="button" class="btn btn-default" id="addConnector"><i class="fa-solid fa-plus"></i>Add connector</button>@endcan
    @can('manage instances')<button type="button" class="btn btn-primary" id="addInstance" @disabled($connectors->isEmpty())><i class="fa-solid fa-plus"></i>Add instance</button>@endcan
</x-page-header>
@can('manage connectors')
<section class="panel"><div class="panel-head"><h2>Connectors</h2></div>
    <table class="table" id="connectorsTable"><thead><tr><th>Name</th><th>API key</th><th>Instances</th><th>Last test</th><th>Status</th><th></th></tr></thead></table>
</section>
@endcan
@can('manage instances')
<section class="panel"><div class="panel-head"><h2>WhatsApp instances</h2></div>
    <table class="table" id="instancesTable"><thead><tr><th>Instance</th><th>Connection</th><th>WhatsApp account</th><th>Webhook</th><th>Last checked</th><th></th></tr></thead></table>
</section>
@endcan

<x-modal id="connectorModal" title="Add connector" :action="route('connectors.store')" table="#connectorsTable" submit="Save connector">
    <div class="field-grid">
        <x-field label="Company" for="connectorCompany" required class="full"><select class="form-select" id="connectorCompany" name="company_id">@foreach($companies as $company)<option value="{{ $company->id }}" @selected($company->id === auth()->user()->activeCompanyId())>{{ $company->name }}</option>@endforeach</select><div class="form-text">The connector, encrypted API key and all linked instances belong only to this company.</div></x-field>
        <x-field label="Name" for="connectorName" required class="full"><input class="form-control" id="connectorName" name="name" maxlength="100"></x-field>
        <x-field label="Provider" for="connectorProvider"><select class="form-select" id="connectorProvider" name="provider">@foreach ($providers as $key => $name)<option value="{{ $key }}">{{ $name }}</option>@endforeach</select></x-field>
        <x-field label="Status" for="connectorActive"><select class="form-select" id="connectorActive" name="is_active"><option value="1">Active</option><option value="0">Inactive</option></select></x-field>
        <input type="hidden" id="credentialSource" name="credential_source" value="database">
        <div class="note good full"><i class="fa-solid fa-lock"></i><div><strong>Company-owned credentials</strong><div>The API key is encrypted in the database and is available only inside this company workspace.</div></div></div>
        <x-field label="Base URL" for="connectorUrl" class="full database-only"><input class="form-control" id="connectorUrl" name="base_url" value="https://waapi.app/api/v1"></x-field>
        <x-field label="API key" for="connectorKey" class="full database-only"><input class="form-control" id="connectorKey" name="api_key" type="password" autocomplete="new-password"><div class="form-text" id="keyHint"></div></x-field>
        <x-field label="Webhook secret" for="connectorSecret" class="full database-only" help="Optional, at least 16 characters. Used to build a private webhook address. Changing it means webhooks must be registered again."><input class="form-control" id="connectorSecret" name="webhook_secret" type="password" autocomplete="new-password"></x-field>
    </div>
</x-modal>
<x-modal id="instanceModal" title="Add WhatsApp instance" :action="route('instances.store')" table="#instancesTable" submit="Add instance">
    <div class="field-grid">
        <x-field label="Connector" for="instanceConnector" required><select class="form-select" id="instanceConnector" name="connector_id">@foreach ($connectors as $connector)<option value="{{ $connector->id }}">{{ $connector->name }}</option>@endforeach</select></x-field>
        <x-field label="Name" for="instanceName" required><input class="form-control" id="instanceName" name="name" maxlength="100" placeholder="Sales number"></x-field>
        <x-field label="Source" for="instanceMode" class="full"><select class="form-select" id="instanceMode" name="mode"><option value="link">Use an instance that already exists at WaAPI</option><option value="create">Create a new instance at WaAPI</option></select></x-field>
        <x-field label="WaAPI instance ID" for="instanceId" class="full" id="linkField" help="The number shown next to the instance in your WaAPI account. Testing the connector lists them too."><input class="form-control" id="instanceId" name="provider_instance_id" inputmode="numeric"></x-field>
        <div class="note warn full" id="createWarning" hidden><i class="fa-solid fa-triangle-exclamation"></i><div>WaAPI may charge your account as soon as a paid instance is created.</div></div>
    </div>
</x-modal>
<x-modal id="qrModal" title="Connect WhatsApp" size="modal-sm">
    <div class="text-center"><div class="qr-frame" id="qrFrame"></div><div id="qrText" aria-live="polite"></div></div>
    <x-slot:footer><button type="button" class="btn btn-default" data-bs-dismiss="modal">Close</button><button type="button" class="btn btn-primary" id="qrRefresh"><i class="fa-solid fa-rotate"></i>Refresh</button></x-slot:footer>
</x-modal>
@endsection
@push('scripts')<script src="{{ asset('js/connectors.js') }}"></script>@endpush
