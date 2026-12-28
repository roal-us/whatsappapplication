@props(['id', 'title', 'size' => '', 'action' => null, 'submit' => 'Save', 'table' => null, 'reset' => false])
<div class="modal fade" id="{{ $id }}" tabindex="-1" aria-labelledby="{{ $id }}Title" aria-hidden="true">
    <div class="modal-dialog modal-dialog-centered modal-dialog-scrollable {{ $size }}">
        @if ($action !== null)
            <form class="modal-content" method="POST" action="{{ $action }}" data-ajax @if($table) data-table="{{ $table }}" @endif @if($reset) data-reset-on-success @endif>
                @csrf
                <input type="hidden" name="_method" value="POST">
        @else
            <div class="modal-content">
        @endif
            <div class="modal-header"><h2 class="modal-title" id="{{ $id }}Title">{{ $title }}</h2><button type="button" class="btn-close" data-bs-dismiss="modal" aria-label="Close"></button></div>
            <div class="modal-body">{{ $slot }}</div>
            @if ($action !== null)
                <div class="modal-footer"><button type="button" class="btn btn-default" data-bs-dismiss="modal">Cancel</button><button type="submit" class="btn btn-primary">{{ $submit }}</button></div>
            </form>
        @else
            @isset($footer)<div class="modal-footer">{{ $footer }}</div>@endisset
            </div>
        @endif
    </div>
</div>
