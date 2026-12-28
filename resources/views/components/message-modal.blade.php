<x-modal id="messageModal" title="Message details" size="modal-lg"><div id="messageDetail"></div></x-modal>
@once
    @push('scripts')<script src="{{ asset('js/message-detail.js') }}?v={{ filemtime(public_path('js/message-detail.js')) }}"></script>@endpush
@endonce
