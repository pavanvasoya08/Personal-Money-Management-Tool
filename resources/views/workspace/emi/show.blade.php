{{--
    One EMI plan: figures, the installment schedule, paying an installment (in full or in part), prepayment,
    foreclosure and the payment history with principal, interest and fee parts.
--}}
@php
    $e = $emi;
    $f = $figures;
    $card = $e->source === 'card_emi';
    $canEdit = auth()->user()->can('update', $e) && $e->status === 'active';
    $unpaid = $installments->filter(fn ($i) => ! in_array($i->status, ['paid', 'waived'], true));
    $purposes = ['disbursement' => 'Loan paid out', 'repayment' => 'Installment', 'prepayment' => 'Prepayment', 'settlement' => 'Foreclosure'];
    $nextLeft = $next ? \App\Support\Money::subtract((string) $next->amount_due, (string) $next->amount_paid) : null;
@endphp
<x-layouts.app :title="$e->name">
    <x-page-header :title="$e->name" :breadcrumbs="[['label' => 'EMI', 'href' => route('workspace.emi.index')], ['label' => $e->reference]]"
        :subtitle="\App\Services\Obligations\EmiManager::SOURCES[$e->source].($e->lenderContact ? ' · '.$e->lenderContact->name : '').($card && $e->card ? ' · '.$e->card->name : '')">
        <x-slot:actions>
            @can('emi.edit')<x-button :href="route('workspace.emi.edit', $e->reference)" variant="default" icon="icon-pencil">Edit</x-button>@endcan
            @can('emi.delete')<x-button variant="outline-danger" icon="icon-trash-2" data-bs-toggle="modal" data-bs-target="#delete-emi">Delete</x-button>@endcan
        </x-slot:actions>
    </x-page-header>

    @if ($e->status === 'draft')
        <x-alert tone="warning">This plan is a draft: its loan amount has not been recorded in full, so no installment is counted yet.</x-alert>
    @elseif ($e->status === 'foreclosed')
        <x-alert tone="secondary">Foreclosed. The remaining installments are waived.</x-alert>
    @elseif ($e->status === 'closed')
        <x-alert tone="success">All installments are paid. This plan is closed.</x-alert>
    @endif
    @if ($card)
        <x-alert tone="info">A card EMI is a repayment schedule only: the purchase is already in the card outstanding, so this plan's principal is not counted again in what you owe. Each installment adds only its interest and fees to the card.</x-alert>
    @endif

    <div class="row g-3 mb-3">
        <div class="col-sm-6 col-xl-3"><x-stat-card label="EMI" icon="icon-calendar-clock" tone="primary"><x-money :amount="(string) $e->emi_amount" /><x-slot:foot>{{ rtrim(rtrim((string) $e->interest_rate_annual, '0'), '.') }}% a year · {{ $f['total_installments'] }} installments</x-slot:foot></x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Outstanding principal" icon="icon-landmark" tone="expense"><x-money :amount="$f['outstanding_principal']" /><x-slot:foot><x-progress :value="(int) $f['progress']" :text="$f['progress'].'%'" label="Principal repaid" /></x-slot:foot></x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Installments" icon="icon-circle-check" tone="income">{{ $f['paid_installments'] }} paid<x-slot:foot>{{ $f['remaining_installments'] }} left · {{ \App\Support\Money::format($f['remaining_emi']) }} including future interest</x-slot:foot></x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Interest paid" icon="icon-percent" tone="warning"><x-money :amount="$f['interest_paid']" /><x-slot:foot>Fees {{ \App\Support\Money::format($f['fees_paid']) }} · total paid {{ \App\Support\Money::format($f['paid_total']) }}</x-slot:foot></x-stat-card></div>
    </div>

    <div class="row g-3">
        @if ($canEdit && $next)
            <div class="col-lg-5">
                <x-section title="Pay an installment">
                    <form method="POST" action="{{ route('workspace.emi.pay', $e->reference) }}" novalidate data-obligation-form>
                        @csrf
                        @include('workspace._duplicate-warning', ['cancel' => route('workspace.emi.show', $e->reference)])
                        <x-form.select name="installment" label="Installment" :value="$next->id" :placeholder="null" :required="true"
                            :options="$unpaid->mapWithKeys(fn ($i) => [$i->id => '#'.$i->installment_no.' · due '.\App\View\Display::calendarDate($i->due_date->format('Y-m-d')).' · '.\App\Support\Money::format(\App\Support\Money::subtract((string) $i->amount_due, (string) $i->amount_paid))])->all()" />
                        <div class="row g-3">
                            <x-form.currency name="amount" label="Amount paid" :value="$nextLeft" :required="true" col="col-sm-6" />
                            <x-form.input type="datetime-local" name="occurred_at" label="When" :value="$now" :required="true" col="col-sm-6" />
                        </div>
                        @if ($card)
                            <p class="fs-sm text-muted">Paid through {{ $e->card?->name }}: it appears on the card's bill.</p>
                        @else
                            <x-form.select name="holding" label="Paid from" :options="$accounts" :value="$defaultAccount" :required="true" placeholder="Choose an account" />
                        @endif
                        <details class="mb-3" @if ($errors->hasAny(['principal_part', 'interest_part', 'fee_part'])) open @endif>
                            <summary class="fs-sm">Principal, interest and fees (from the lender's statement)</summary>
                            <p class="fs-sm text-muted mt-2">Leave principal and interest empty to apply interest first, then principal. Late fees or GST go in Fees and are added to the amount.</p>
                            <div class="row g-3">
                                <x-form.currency name="principal_part" label="Principal" col="col-sm-4" />
                                <x-form.currency name="interest_part" label="Interest" col="col-sm-4" />
                                <x-form.currency name="fee_part" label="Fees" col="col-sm-4" />
                            </div>
                        </details>
                        <x-button type="submit" icon="icon-check" data-loading-text="Saving…">Record payment</x-button>
                    </form>
                </x-section>

                <x-section title="Prepay or foreclose" class="mt-3">
                    <details>
                        <summary class="fs-sm">Pay extra principal</summary>
                        <form method="POST" action="{{ route('workspace.emi.prepay', $e->reference) }}" novalidate class="mt-2">
                            @csrf
                            <div class="row g-3">
                                <x-form.currency name="amount" label="Extra principal" :required="true" col="col-sm-6" id="prepay-amount" />
                                <x-form.input type="datetime-local" name="occurred_at" label="When" :value="$now" :required="true" col="col-sm-6" id="prepay-when" />
                            </div>
                            @unless ($card)<x-form.select name="holding" label="Paid from" :options="$accounts" :value="$defaultAccount" :required="true" placeholder="Choose an account" id="prepay-holding" />@endunless
                            <div class="mb-3">
                                <span class="form-label d-block">Afterwards</span>
                                <x-segmented name="keep" label="Afterwards" :options="['emi' => 'Keep the EMI, finish sooner', 'tenure' => 'Keep the months, lower the EMI']" value="emi" />
                                <x-form.error name="keep" />
                            </div>
                            <x-button type="submit" variant="default" icon="icon-check">Record prepayment</x-button>
                        </form>
                    </details>
                    <details class="mt-2">
                        <summary class="fs-sm">Foreclose (pay it all off)</summary>
                        <form method="POST" action="{{ route('workspace.emi.foreclose', $e->reference) }}" novalidate class="mt-2">
                            @csrf
                            <p class="fs-sm">Pays the outstanding principal of {{ \App\Support\Money::format($f['outstanding_principal']) }}. Any foreclosure charge goes in Charge and counts as an expense (Loan Fees). The remaining installments are waived.</p>
                            <div class="row g-3">
                                <x-form.currency name="fee_part" label="Charge" col="col-sm-6" id="foreclose-fee" />
                                <x-form.input type="datetime-local" name="occurred_at" label="When" :value="$now" :required="true" col="col-sm-6" id="foreclose-when" />
                            </div>
                            @unless ($card)<x-form.select name="holding" label="Paid from" :options="$accounts" :value="$defaultAccount" :required="true" placeholder="Choose an account" id="foreclose-holding" />@endunless
                            <x-button type="submit" variant="outline-danger" icon="icon-check">Foreclose</x-button>
                        </form>
                    </details>
                </x-section>
            </div>
        @endif
        <div class="{{ $canEdit && $next ? 'col-lg-7' : 'col-12' }}">
            <x-section title="Schedule">
                <div class="table-responsive pmm-schedule">
                    <table class="table pmm-table pmm-table-plain mb-0">
                        <thead><tr><th scope="col">#</th><th scope="col">Due</th><th scope="col" class="text-end">Principal</th><th scope="col" class="text-end">Interest</th><th scope="col" class="text-end">Amount</th><th scope="col" class="text-end">Paid</th><th scope="col">Status</th></tr></thead>
                        <tbody>
                            @foreach ($installments as $i)
                                <tr @class(['table-active' => $next && $next->id === $i->id])>
                                    <td>{{ $i->installment_no }}</td>
                                    <td class="text-nowrap">{{ \App\View\Display::calendarDate($i->due_date->format('Y-m-d')) }}</td>
                                    <td class="text-end text-nowrap">{{ \App\Support\Money::format((string) $i->principal_component) }}</td>
                                    <td class="text-end text-nowrap">{{ \App\Support\Money::format((string) $i->interest_component) }}</td>
                                    <td class="text-end text-nowrap">{{ \App\Support\Money::format((string) $i->amount_due) }}</td>
                                    <td class="text-end text-nowrap">{{ \App\Support\Money::format((string) $i->amount_paid) }}</td>
                                    <td><x-status-badge :status="$i->status" :label="\App\Services\Obligations\EmiManager::INSTALLMENT_STATUSES[$i->status] ?? $i->status" /></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </x-section>
            <x-section title="Payment history" class="mt-3">
                @if ($history === [] && $purchases === [])
                    <p class="text-muted mb-0">Nothing recorded yet.</p>
                @else
                    <div class="table-responsive">
                        <table class="table pmm-table pmm-table-plain mb-0">
                            <thead><tr><th scope="col">When</th><th scope="col">Entry</th><th scope="col" class="text-end">Amount</th><th scope="col" class="text-end">Principal</th><th scope="col" class="text-end">Interest</th><th scope="col" class="text-end">Fees</th></tr></thead>
                            <tbody>
                                @foreach ($purchases as $p)
                                    <tr>
                                        <td class="text-nowrap">{{ \App\View\Display::dateTime((string) $p->occurred_at) }}</td>
                                        <td><span class="pmm-cell-title">Paid to seller</span><div class="pmm-cell-sub"><a class="ref" href="{{ route('workspace.transactions.show', $p->reference) }}">{{ $p->reference }}</a> {{ $p->description }}</div></td>
                                        <td class="text-end text-nowrap">{{ \App\Support\Money::format((string) $p->amount) }}</td>
                                        <td class="text-end text-muted" colspan="3">Expense when bought</td>
                                    </tr>
                                @endforeach
                                @foreach ($history as $h)
                                    <tr>
                                        <td class="text-nowrap">{{ \App\View\Display::dateTime((string) $h->occurred_at) }}</td>
                                        <td><span class="pmm-cell-title">{{ $purposes[$h->purpose] ?? ucfirst($h->purpose) }}{{ $h->installment_no ? ' #'.$h->installment_no : '' }}</span><div class="pmm-cell-sub"><a class="ref" href="{{ route('workspace.transactions.show', $h->reference) }}">{{ $h->reference }}</a></div></td>
                                        <td class="text-end text-nowrap">{{ \App\Support\Money::format((string) $h->amount_applied) }}</td>
                                        <td class="text-end text-nowrap">{{ \App\Support\Money::format((string) $h->principal_part) }}</td>
                                        <td class="text-end text-nowrap">{{ \App\Support\Money::format((string) $h->interest_part) }}</td>
                                        <td class="text-end text-nowrap">{{ \App\Support\Money::format((string) $h->fee_part) }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                        </table>
                    </div>
                @endif
            </x-section>
        </div>
    </div>

    @can('emi.delete')
        <x-slot:drawers>
            <x-confirm-modal id="delete-emi" :title="'Delete '.$e->name.'?'" :action="route('workspace.emi.destroy', $e->reference)" method="DELETE" tone="danger" confirm-label="Move to Recycle Bin">The plan, its schedule and all its entries (loan paid out, purchases, payments) go to the Recycle Bin together, and balances are worked out again. You can restore them together.</x-confirm-modal>
        </x-slot:drawers>
    @endcan
    @include('workspace._related', ['type' => 'emi', 'record' => $emi])
</x-layouts.app>
