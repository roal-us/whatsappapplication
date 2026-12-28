@extends('layouts.app')
@section('title', 'System health')
@section('content')
<x-page-header title="System health" text="Checks refresh every 30 seconds." />
<section class="panel"><ul class="list-rows" id="checks"><li class="muted">Running checks…</li></ul></section>
<section class="panel"><div class="panel-head"><div><h2>Latest provider API requests</h2><p>Without credentials, recipients or message text</p></div></div><div class="table-scroll"><table class="table"><thead><tr><th>Time</th><th>Request</th><th>HTTP</th><th>Outcome</th><th class="text-end">Duration</th></tr></thead><tbody id="requests"></tbody></table></div></section>
@endsection
@push('scripts')
<script>
    App.poll(async () => {
        const { data } = await App.request('GET', '/health', null, { quiet: true });
        App.updateHealth?.(data.overall);
        const labels = { ok: 'Healthy', warning: 'Attention', down: 'Problem' };
        $('#checks').html(data.checks.map((check) => `<li><div class="grow"><div>${App.esc(check.name)}</div><div class="small-text muted">${App.esc(check.detail)}</div></div>${App.badge(check.status, labels[check.status])}</li>`).join(''));
        $('#requests').html(data.requests.map((request) => `<tr><td>${App.esc(request.at)}</td><td><code class="small-text">${App.esc(request.method)} ${App.esc(request.endpoint)}</code></td><td>${App.esc(request.http_status ?? '–')}</td><td>${App.badge(request.outcome === 'success' ? 'success' : 'failed', App.label(request.outcome))}</td><td class="text-end num">${App.number(request.duration_ms)} ms</td></tr>`).join('') || '<tr><td colspan="5" class="empty">No request was made yet.</td></tr>');
        return 30;
    });
</script>
@endpush
