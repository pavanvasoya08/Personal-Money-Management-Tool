{{--
    Report period picker (ReportPeriod): period type, a date inside it, or a custom range, plus previous / next.
    $period: ReportPeriod; $route: route name; $keep: other query values to carry (grouping, kind).
--}}
@php $keep = $keep ?? []; $p = $period; @endphp
<form method="GET" action="{{ route($route) }}" class="pmm-report-period" data-report-period>
    @foreach ($keep as $k => $v)<input type="hidden" name="{{ $k }}" value="{{ $v }}">@endforeach
    <div class="d-flex flex-wrap align-items-end gap-2">
        <div>
            <label class="form-label d-block fs-xs mb-1" for="rp-period">Period</label>
            <select id="rp-period" name="period" class="form-select form-select-sm w-auto" data-period-type>
                @foreach (\App\Services\Reporting\ReportPeriod::TYPES as $key => $label)
                    <option value="{{ $key }}" @selected($p->type === $key)>{{ $label }}</option>
                @endforeach
            </select>
        </div>
        <div data-period-show="month quarter fy year" @if ($p->type === 'custom') hidden @endif>
            <label class="form-label d-block fs-xs mb-1" for="rp-at">Includes</label>
            <input id="rp-at" type="date" name="at" class="form-control form-control-sm" value="{{ $p->type === 'custom' ? '' : $p->period->start }}" @disabled($p->type === 'custom')>
        </div>
        <div data-period-show="custom" @if ($p->type !== 'custom') hidden @endif>
            <label class="form-label d-block fs-xs mb-1" for="rp-from">From</label>
            <input id="rp-from" type="date" name="from" class="form-control form-control-sm" value="{{ $p->type === 'custom' ? $p->period->start : '' }}" @disabled($p->type !== 'custom')>
        </div>
        <div data-period-show="custom" @if ($p->type !== 'custom') hidden @endif>
            <label class="form-label d-block fs-xs mb-1" for="rp-to">To</label>
            <input id="rp-to" type="date" name="to" class="form-control form-control-sm" value="{{ $p->type === 'custom' ? $p->period->end : '' }}" @disabled($p->type !== 'custom')>
        </div>
        <x-button type="submit" variant="default" size="sm" icon="icon-refresh-cw">Show</x-button>
    </div>
    <div class="d-flex align-items-center gap-2 mt-2">
        @if ($p->previous)<x-icon-button :href="route($route, $keep + $p->parameters($p->previous))" icon="icon-chevron-left" :label="'Previous: '.$p->previous->label" />@endif
        <span class="fw-semibold">{{ $p->period->label }}</span>
        <span class="fs-sm text-muted">{{ $p->period->range() }}</span>
        @if ($p->next)<x-icon-button :href="route($route, $keep + $p->parameters($p->next))" icon="icon-chevron-right" :label="'Next: '.$p->next->label" />@endif
    </div>
</form>
