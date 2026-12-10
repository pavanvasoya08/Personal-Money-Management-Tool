{{--
    Toast area (top right). Server messages: session()->flash('toasts', [['title' => …, 'message' => …,
    'tone' => 'success|info|warning|danger']]). Never put amounts, codes or other secrets in a toast.
--}}
<div class="toast-container position-fixed top-0 end-0 p-3" data-toast-stack aria-live="polite" aria-atomic="false">
    @foreach ((array) session('toasts', []) as $toast)
        @php $tone = $toast['tone'] ?? 'success'; @endphp
        <div class="toast" role="{{ $tone === 'danger' ? 'alert' : 'status' }}" aria-live="{{ $tone === 'danger' ? 'assertive' : 'polite' }}" aria-atomic="true">
            <div class="toast-body d-flex gap-2 align-items-start">
                <i class="bi {{ ['success' => 'bi-check-circle-fill text-success', 'danger' => 'bi-x-octagon-fill text-danger', 'warning' => 'bi-exclamation-triangle-fill text-warning'][$tone] ?? 'bi-info-circle-fill text-info' }} fs-5" aria-hidden="true"></i>
                <div class="flex-grow-1">
                    <div class="fw-semibold">{{ $toast['title'] ?? '' }}</div>
                    @if (! empty($toast['message']))<div class="text-muted">{{ $toast['message'] }}</div>@endif
                </div>
                <button type="button" class="btn-close" data-bs-dismiss="toast" aria-label="Close"></button>
            </div>
        </div>
    @endforeach
</div>
