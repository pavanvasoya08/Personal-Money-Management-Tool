{{-- Breakdown rows (Breakdown service): name, amount, share of the total. $rows, $label, $empty. --}}
@if ($rows === [])
    <p class="text-muted mb-0">{{ $empty ?? 'Nothing in this period.' }}</p>
@else
    <div class="table-responsive">
        <table class="table table-sm align-middle mb-0 pmm-breakdown">
            <thead><tr><th scope="col">{{ $label }}</th><th scope="col" class="text-end">Amount</th><th scope="col" class="pmm-share-col">Share</th></tr></thead>
            <tbody>
                @foreach ($rows as $row)
                    <tr>
                        <td>{{ $row['name'] }}</td>
                        <td class="text-end text-nowrap"><x-money :amount="$row['amount']" /></td>
                        <td><x-progress :value="(int) $row['share']" :text="$row['share'].'%'" :label="$row['name'].' share'" /></td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
@endif
