{{--
    New or edit What If scenario. $baseline: the real starting point (WhatIfSimulator::baseline), shown read only.
    $values: current assumptions. Saving runs the projection; nothing real changes.
--}}
@use('App\Support\Money')
@use('App\Services\Simulator\WhatIfSimulator')
@php
    $editing = $scenario !== null;
    $title = $editing ? 'Edit '.$scenario->name : 'New What If scenario';
    $cancel = $editing ? route('workspace.simulator.show', $scenario->id) : route('workspace.simulator.index');
    $v = fn (string $k, $default = '') => old($k, $values[$k] ?? $default);
    $emis = collect($baseline['emis'])->mapWithKeys(fn ($e) => [$e['reference'] => $e['name'].' · '.Money::format($e['outstanding']).' left'])->all();
    $goals = collect($baseline['goals'])->mapWithKeys(fn ($g) => [$g['reference'] => $g['name'].' · '.Money::format($g['saved']).' of '.Money::format($g['target'])])->all();
    $zero = fn ($x) => in_array((string) $x, ['0', '0.0', '0.00', ''], true) ? '' : $x;
@endphp
<x-layouts.app :title="$title">
    <x-page-header :title="$title" :breadcrumbs="array_filter([['label' => 'What If simulator', 'href' => route('workspace.simulator.index')], $editing ? ['label' => $scenario->name, 'href' => $cancel] : null, ['label' => $editing ? 'Edit' : 'New']])" />

    <form method="POST" action="{{ $editing ? route('workspace.simulator.update', $scenario->id) : route('workspace.simulator.store') }}" novalidate>
        @csrf
        @if ($editing) @method('PUT') @endif
        <div class="row g-3">
            <div class="col-lg-8">
                <x-section title="Scenario">
                    <div class="row g-3">
                        <x-form.input name="name" label="Name" :value="$editing ? $scenario->name : null" :required="true" maxlength="150" placeholder="For example: Rent goes up" col="col-md-8" />
                        <x-form.select name="months" label="Project for" :options="WhatIfSimulator::HORIZONS" :value="(string) $v('months', 24)" :placeholder="null" col="col-md-4" />
                    </div>
                </x-section>
                <x-section title="Income and spending" subtitle="Applied every month to your 3-month averages." class="mt-3">
                    <div class="row g-3">
                        <x-form.input name="income_pct" label="Income change %" :value="$zero($v('income_pct'))" inputmode="decimal" placeholder="0" col="col-md-6" help="For example −15 for a 15% drop." />
                        <x-form.input name="income_extra" label="Extra income a month (₹)" :value="$zero($v('income_extra'))" inputmode="decimal" placeholder="0" col="col-md-6" help="Use a minus sign for less." />
                        <x-form.input name="expense_pct" label="Expense change %" :value="$zero($v('expense_pct'))" inputmode="decimal" placeholder="0" col="col-md-6" help="For example 10 for 10% more." />
                        <x-form.input name="expense_extra" label="Extra spending a month (₹)" :value="$zero($v('expense_extra'))" inputmode="decimal" placeholder="0" col="col-md-6" help="Use a minus sign to spend less." />
                    </div>
                </x-section>
                <x-section title="Extra EMI prepayment" subtitle="One-off, on one of your active EMI plans." class="mt-3">
                    @if ($emis === [])
                        <p class="text-muted mb-0">You have no active EMI plans.</p>
                    @else
                        <div class="row g-3">
                            <x-form.select name="prepay_emi" label="EMI plan" :options="$emis" :value="$v('prepay_emi')" placeholder="None" col="col-md-6" />
                            <x-form.currency name="prepay_amount" label="Prepayment" :value="$zero($v('prepay_amount'))" col="col-md-3" />
                            <x-form.input type="number" name="prepay_month" label="In month" :value="$v('prepay_month', 1)" min="1" max="60" col="col-md-3" />
                            <x-form.select name="prepay_mode" label="After the prepayment" :options="WhatIfSimulator::MODES" :value="$v('prepay_mode', 'keep_emi')" :placeholder="null" col="col-md-6" />
                        </div>
                    @endif
                </x-section>
                <x-section title="Extra goal contribution" subtitle="Added every month, on top of your recent average." class="mt-3">
                    @if ($goals === [])
                        <p class="text-muted mb-0">You have no active goals.</p>
                    @else
                        <div class="row g-3">
                            <x-form.select name="goal" label="Goal" :options="$goals" :value="$v('goal')" placeholder="None" col="col-md-8" />
                            <x-form.currency name="goal_extra" label="Extra a month" :value="$zero($v('goal_extra'))" col="col-md-4" />
                        </div>
                    @endif
                </x-section>
            </div>
            <div class="col-lg-4">
                <x-section title="Starting point" :subtitle="'Your real figures, averaged over '.\App\View\Display::calendarDate($baseline['months'][0]).' – '.\App\View\Display::calendarDate($baseline['months'][1]).'.'">
                    <ul class="list-unstyled mb-0 pmm-figure-list">
                        <li><span>Income a month</span><span class="fw-semibold">{{ Money::format($baseline['income']) }}</span></li>
                        <li><span>Expenses a month <span class="pmm-cell-sub">incl. {{ Money::format($baseline['interest_and_fees']) }} loan interest and fees</span></span><span class="fw-semibold">{{ Money::format($baseline['expense']) }}</span></li>
                        <li><span>Cash and bank now</span><span class="fw-semibold">{{ Money::format($baseline['cash']) }}</span></li>
                        <li><span>Net worth now</span><x-money :amount="$baseline['net_worth']" /></li>
                    </ul>
                </x-section>
                <x-alert tone="secondary" icon="icon-flask-conical" class="mt-3">A scenario is a projection only. It never creates a transaction, a reminder or an alert, and never changes a balance, a goal or your net worth.</x-alert>
            </div>
        </div>
        <x-form.actions class="mt-3">
            <x-button :href="$cancel" variant="default">Cancel</x-button>
            <x-button type="submit" icon="icon-play" data-loading-text="Running…">{{ $editing ? 'Save and run' : 'Save and run' }}</x-button>
        </x-form.actions>
    </form>
</x-layouts.app>
