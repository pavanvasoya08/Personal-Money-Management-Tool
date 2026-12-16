{{--
    Add or edit a budget. A budget has a total limit, category lines, or both. The period type decides how the
    start date is read: for a repeating budget it is any day inside the first period (the period's own dates
    are stored); a custom budget uses its two dates and does not repeat.
--}}
@php
    $editing = $budget !== null;
    $type = old('period_type', $values['period_type']);
    $lines = array_values((array) old('lines', $values['lines'] ?? []));
    while (count($lines) < 1) {
        $lines[] = ['category_id' => null, 'limit_amount' => null];
    }
    $title = $editing ? 'Edit '.$budget->name : 'New budget';
    $cancel = $editing ? route('workspace.budgets.show', $budget->reference) : route('workspace.budgets.index');
@endphp
<x-layouts.app :title="$title">
    <x-page-header :title="$title" :breadcrumbs="array_filter([['label' => 'Budgets', 'href' => route('workspace.budgets.index')], $editing ? ['label' => $budget->reference, 'href' => $cancel] : null, ['label' => $editing ? 'Edit' : 'New']])"
        subtitle="Limits only — spending is always worked out from your transactions." />

    <form method="POST" action="{{ $editing ? route('workspace.budgets.update', $budget->reference) : route('workspace.budgets.store') }}" novalidate data-warn-unsaved data-budget-form>
        @csrf
        @if ($editing) @method('PUT') @endif
        <div class="row g-3">
            <div class="col-lg-8">
                <x-section title="Budget">
                    <x-form.input name="name" label="Name" :value="$budget?->name" :required="true" maxlength="150" placeholder="For example: Monthly household" />
                    <div class="row g-3">
                        <x-form.select name="period_type" label="Period" :options="\App\Services\Planning\PeriodCalculator::TYPES" :value="$type" :placeholder="null" :required="true" col="col-md-6" data-budget-type
                            help="Quarters and financial years follow your financial-year start month (Preferences)." />
                        <x-form.input type="date" name="start_date" label="Starts" :value="$values['start_date']" :required="true" col="col-md-6"
                            help="Any day in the first period; for Custom, the first day." />
                    </div>
                    <div class="row g-3" data-show-when="custom">
                        <x-form.input type="date" name="end_date" label="Ends" :value="$values['end_date'] ?? null" :required="true" col="col-md-6" />
                    </div>
                    <div data-show-unless="custom">
                        <x-form.check type="switch" name="repeats" label="Starts again every period" :checked="(bool) old('repeats', $values['repeats'])"
                            help="Turn off for a one-time budget, such as a single month." />
                    </div>
                </x-section>

                <x-section title="Limits" class="mt-3" subtitle="Set a total, add categories, or both. A main category includes its subcategories.">
                    <x-form.currency name="total_limit" label="Total limit" :value="$budget?->total_limit !== null ? (string) $budget->total_limit : null"
                        help="Optional. Without categories, the total covers all your spending; with categories and no total, the limit is the sum of their limits." />

                    <div class="pmm-split mb-1" data-repeater data-repeater-min="0">
                        <div class="pmm-split-head">
                            <span class="form-label mb-0">Categories</span>
                            <span class="fs-sm text-muted" data-line-sum aria-live="polite"></span>
                        </div>
                        <div class="pmm-split-rows" data-repeater-rows>
                            @foreach ($lines as $i => $row)
                                @include('workspace.budgets._line', ['i' => $i, 'row' => (array) $row])
                            @endforeach
                        </div>
                        <template data-repeater-template>
                            @include('workspace.budgets._line', ['i' => '__INDEX__', 'row' => []])
                        </template>
                        <button type="button" class="btn btn-plain btn-sm mt-1" data-repeater-add><i class="icon-plus" aria-hidden="true"></i> Add a category</button>
                        <x-form.error name="lines" />
                    </div>
                </x-section>
            </div>
            <div class="col-lg-4">
                <x-section title="Alerts">
                    <x-form.input type="number" name="alert_threshold_percent" label="Alert me at" :value="old('alert_threshold_percent', $values['alert_threshold_percent'])" min="1" max="100"
                        help="A dashboard notification (and an email, unless turned off in Preferences) the first time spending reaches this share of the limit in a period. Leave empty for no alerts." />
                    @if ($editing)
                        <x-form.select name="status" label="Status" :options="\App\Services\Planning\BudgetManager::STATUSES" :value="old('status', $values['status'])" :placeholder="null"
                            help="Archived budgets keep their history and send no alerts." />
                    @endif
                </x-section>
            </div>
        </div>
        <x-form.actions class="mt-3">
            <x-button :href="$cancel" variant="default">Cancel</x-button>
            <x-button type="submit" icon="icon-check" data-loading-text="Saving…">{{ $editing ? 'Save changes' : 'Create budget' }}</x-button>
        </x-form.actions>
    </form>
</x-layouts.app>
