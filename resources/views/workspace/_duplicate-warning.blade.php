{{--
    Possible duplicate warning (MRD Part 9): shown inside a form after the service found similar entries. A
    warning, never a block: "save anyway" submits the same form again with confirm_duplicate=1.
    Expects $cancel (URL).
--}}
@php $duplicates = session('duplicates', []); @endphp
@if ($duplicates)
    <div class="pmm-duplicate-warning mb-3" role="alert">
        <div class="d-flex gap-2 align-items-start">
            <i class="icon-copy text-warning fs-lg" aria-hidden="true"></i>
            <div class="flex-grow-1">
                <strong>This looks like {{ count($duplicates) === 1 ? 'an entry' : 'entries' }} you already recorded.</strong>
                <div class="fs-sm text-muted mb-2">Same type, amount, account or card and payee within 24 hours. Check before saving; nothing has been saved yet.</div>
                <ul class="list-unstyled mb-2 fs-sm">
                    @foreach ($duplicates as $match)
                        <li class="d-flex flex-wrap gap-2 py-1">
                            <a class="ref" href="{{ route('workspace.transactions.show', $match['reference']) }}" target="_blank" rel="noopener">{{ $match['reference'] }}</a>
                            <span>{{ \App\View\Display::dateTime($match['occurred_at']) }}</span>
                            <span>{{ \App\Support\Money::format($match['amount']) }}</span>
                            @if ($match['description'])<span class="text-muted">{{ $match['description'] }}</span>@endif
                        </li>
                    @endforeach
                </ul>
                <div class="d-flex flex-wrap gap-2">
                    <x-button type="submit" name="confirm_duplicate" value="1" variant="default" icon="icon-check">It's not a duplicate — save anyway</x-button>
                    <x-button :href="$cancel" variant="plain">Don't save</x-button>
                </div>
            </div>
        </div>
    </div>
@endif
