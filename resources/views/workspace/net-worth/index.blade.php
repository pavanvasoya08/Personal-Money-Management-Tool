{{--
    Net Worth (Tracked Accounts), D-10. Figures from the shared NetWorth service; this view only presents them.
--}}
@use('App\Support\Money')
@php $groups = $worth['groups']; @endphp
<x-layouts.app title="Net worth">
    <x-page-header title="Net worth" subtitle="Net Worth (Tracked Accounts): what your recorded accounts, cards, loans and EMI plans add up to right now." />

    <div class="row g-3 mb-3">
        <div class="col-md-4">
            <x-stat-card label="Net worth (tracked accounts)" icon="icon-scale" :tone="Money::isNegative($worth['net_worth']) ? 'expense' : 'primary'"><x-money :amount="$worth['net_worth']" size="lg" /><x-slot:foot>Assets − liabilities</x-slot:foot></x-stat-card>
        </div>
        <div class="col-md-4">
            <x-stat-card label="Assets" icon="icon-wallet" tone="income">{{ Money::format($worth['assets']) }}<x-slot:foot>Balances, prepaid cards and money lent</x-slot:foot></x-stat-card>
        </div>
        <div class="col-md-4">
            <x-stat-card label="Liabilities" icon="icon-landmark" tone="expense">{{ Money::format($worth['liabilities']) }}<x-slot:foot>Card outstanding, money borrowed, EMI principal</x-slot:foot></x-stat-card>
        </div>
    </div>

    <div class="row g-3 mb-3">
        @foreach (['asset' => ['Assets', $worth['assets']], 'liability' => ['Liabilities', $worth['liabilities']]] as $side => [$sideLabel, $sideTotal])
            <div class="col-lg-6">
                <x-section :title="$sideLabel" body-class="pmm-card-body pt-0">
                    <x-slot:actions><span class="fw-semibold">{{ Money::format($sideTotal) }}</span></x-slot:actions>
                    @php $shown = array_filter($groups, fn ($g) => $g['side'] === $side && $g['lines'] !== []); @endphp
                    @forelse ($shown as $key => $group)
                        <div class="pmm-worth-group">
                            <div class="pmm-worth-head"><h3 class="h6 mb-0">{{ $group['label'] }}</h3><span class="fw-semibold">{{ Money::format($group['total']) }}</span></div>
                            <ul class="list-unstyled mb-0">
                                @foreach ($group['lines'] as $line)
                                    <li class="pmm-worth-line">
                                        <span class="min-w-0">
                                            <a href="{{ route($line['route'], $line['reference']) }}" class="text-truncate d-inline-block mw-100">{{ $line['name'] }}</a>
                                            <span class="pmm-cell-sub"><span class="ref">{{ $line['reference'] }}</span>@if ($line['note']) · {{ $line['note'] }}@endif</span>
                                        </span>
                                        <x-money :amount="$line['amount']" />
                                    </li>
                                @endforeach
                            </ul>
                        </div>
                    @empty
                        <x-state kind="empty" :icon="$side === 'asset' ? 'icon-wallet' : 'icon-landmark'" :title="'No '.strtolower($sideLabel)">
                            {{ $side === 'asset' ? 'Add a bank or cash account to start tracking what you own.' : 'Nothing owed on your cards, loans or EMI plans.' }}
                        </x-state>
                    @endforelse
                </x-section>
            </div>
        @endforeach
    </div>

    @if ($worth['excluded'] !== [])
        <x-section title="Not included" subtitle="These accounts are set not to count in net worth (edit the account to change this)." class="mb-3">
            <ul class="list-unstyled mb-0">
                @foreach ($worth['excluded'] as $line)
                    <li class="pmm-worth-line"><span><a href="{{ route($line['route'], $line['reference']) }}">{{ $line['name'] }}</a> <span class="ref fs-xs">{{ $line['reference'] }}</span></span><x-money :amount="$line['amount']" /></li>
                @endforeach
            </ul>
        </x-section>
    @endif

    <x-alert tone="secondary" icon="icon-info">
        <strong>How this is worked out.</strong> Liabilities use the principal still owed; future interest is not a debt until it falls due.
        A card EMI adds nothing here because the card outstanding already holds that debt. Closed accounts and cards keep counting what is left on them,
        written-off loans count as zero, and records in the Recycle Bin do not count. Property, vehicles and investments are not tracked, so they are not included.
    </x-alert>
</x-layouts.app>
