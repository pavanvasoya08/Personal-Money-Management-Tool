{{--
    LOCAL-ONLY component gallery (route registered only when APP_ENV=local and PMM_COMPONENT_GALLERY=true).
    Every name, amount and reference below is fictional; nothing is read from the database, and the account
    and navigation shown are static previews — not authentication or workspace switching.
--}}
@php
    $sample = [
        ['ref' => 'TXN-000248', 'date' => '2026-12-08', 'desc' => 'Weekly groceries', 'type' => 'expense', 'status' => 'completed', 'amount' => '3245.60'],
        ['ref' => 'TXN-000247', 'date' => '2026-12-07', 'desc' => 'Move to household account', 'type' => 'transfer', 'status' => 'completed', 'amount' => '25000.00'],
        ['ref' => 'TXN-000246', 'date' => '2026-12-05', 'desc' => 'Salary — December', 'type' => 'income', 'status' => 'pending', 'amount' => '112500.00'],
        ['ref' => 'TXN-000245', 'date' => '2026-12-04', 'desc' => 'Refund — headphones', 'type' => 'refund', 'status' => 'completed', 'amount' => '1499.00'],
        ['ref' => 'TXN-000244', 'date' => '2026-12-03', 'desc' => 'Repayment to Kiran', 'type' => 'obligation_out', 'status' => 'failed', 'amount' => '5000.00'],
    ];
    $navigation = [
        'home' => '#', 'search' => '#', 'help' => '#',
        'switcher' => ['personal' => '#', 'admin' => '#'],
        'sections' => [
            ['label' => 'Overview', 'items' => [['label' => 'Dashboard', 'icon' => 'icon-layout-dashboard', 'href' => '#', 'active' => false]]],
            ['label' => 'Money', 'items' => [
                ['label' => 'Transactions', 'icon' => 'icon-arrow-left-right', 'href' => '#', 'active' => true],
                ['label' => 'Accounts', 'icon' => 'icon-landmark', 'href' => '#', 'active' => false],
            ]],
            ['label' => 'Obligations', 'items' => [['label' => 'Payment reminders', 'icon' => 'icon-bell', 'href' => '#', 'active' => false, 'badge' => 2]]],
        ],
    ];
    $account = ['name' => 'Rohan Sharma', 'email' => 'rohan@example.test', 'type_label' => 'Regular User', 'unread_notifications' => 3, 'notifications_url' => '#', 'links' => [['label' => 'My profile', 'icon' => 'icon-user', 'href' => '#']], 'logout_url' => null];
    $paginator = new \Illuminate\Pagination\LengthAwarePaginator(array_slice($sample, 0, 5), 23, 5, (int) request('page', 1), ['path' => url()->current(), 'query' => request()->query()]);
    $chart = ['type' => 'bar', 'data' => ['labels' => ['Jul', 'Aug', 'Sep', 'Oct', 'Nov', 'Dec'], 'datasets' => [
        ['label' => 'Income', 'data' => [112500, 118200, 112500, 121000, 117950, 112500]],
        ['label' => 'Expenses', 'data' => [61200, 70450, 58900, 74120, 61284, 35790.6]],
    ]]];
@endphp
<x-layouts.app title="Component gallery" :navigation="$navigation" :account="$account">
    <x-slot:banner>
        <div class="pmm-demo-banner" role="note">Local component gallery · fictional data · not a working screen</div>
    </x-slot:banner>

    <x-page-header title="Component gallery" subtitle="Every reusable Blade component, rendered with fictional data." :breadcrumbs="[['label' => 'Development', 'href' => '#'], ['label' => 'Components']]">
        <x-slot:actions>
            <x-period-select />
            <x-button variant="default" icon="icon-download">Export</x-button>
            <x-button icon="icon-plus">Add transaction</x-button>
        </x-slot:actions>
    </x-page-header>

    <x-alert tone="info" icon="icon-snowflake"><strong>November 2026 is now frozen.</strong> <x-data-mode mode="frozen" detail="Generated 5 Dec 2026, 02:00" /></x-alert>

    <div class="row g-3 mb-3">
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Income" icon="icon-arrow-down-left" tone="income"><x-money amount="112500.00" type="income" /><x-slot:foot>Completed in December</x-slot:foot></x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Expenses" icon="icon-arrow-up-right" tone="expense"><x-money amount="35790.60" type="expense" /></x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Net savings" icon="icon-piggy-bank"><x-money amount="76709.40" /></x-stat-card></div>
        <div class="col-sm-6 col-xl-3"><x-stat-card label="Overdrawn account" icon="icon-landmark" tone="muted"><x-money amount="-2450.00" /><x-slot:foot><x-data-mode mode="live" /></x-slot:foot></x-stat-card></div>
    </div>

    <div class="row g-3 mb-3">
        <div class="col-xl-8">
            <x-section title="Income and expenses" subtitle="Fictional figures">
                <x-chart id="gallery-chart" :config="$chart" label="Bar chart of fictional monthly income and expenses" />
            </x-section>
        </div>
        <div class="col-xl-4">
            <x-section title="Budgets and goals">
                <p class="fs-sm mb-1">Household</p><x-progress :value="77" kind="budget" label="Household budget used" class="mb-3" />
                <p class="fs-sm mb-1">Dining (over budget)</p><x-progress :value="114" kind="budget" label="Dining budget used" class="mb-3" />
                <p class="fs-sm mb-1">Emergency fund</p><x-progress :value="62" label="Emergency fund saved" class="mb-3" />
                <p class="fs-sm mb-1">Due dates</p>
                <div class="d-flex flex-wrap gap-2"><x-due-indicator due="2026-12-05" today="2026-12-09" /> <x-due-indicator due="2026-12-09" today="2026-12-09" /> <x-due-indicator due="2026-12-12" today="2026-12-09" /></div>
            </x-section>
        </div>
    </div>

    <x-table label="Transactions (fictional)" :selectable="true" class="mb-3">
        <x-slot:toolbar>
            <x-table.toolbar placeholder="Search by reference or description…">
                <select name="type" class="form-select w-auto" aria-label="Type" data-auto-submit>
                    <option value="">Type: All</option><option value="income">Income</option><option value="expense">Expense</option>
                </select>
                <x-button variant="default" icon="icon-sliders-horizontal" data-bs-toggle="offcanvas" data-bs-target="#gallery-filters" aria-controls="gallery-filters">More filters</x-button>
            </x-table.toolbar>
        </x-slot:toolbar>
        <x-slot:bulk>
            <x-button size="sm" variant="default" icon="icon-download">Export selected</x-button>
            <x-button size="sm" variant="outline-danger" icon="icon-trash-2" data-bs-toggle="modal" data-bs-target="#gallery-delete">Move to Recycle Bin</x-button>
        </x-slot:bulk>
        <x-slot:head>
            <x-table.sort column="date">Date</x-table.sort>
            <th scope="col">Description</th>
            <th scope="col">Type</th>
            <th scope="col">Status</th>
            <x-table.sort column="amount" align="end">Amount</x-table.sort>
            <th scope="col" class="col-actions"><span class="visually-hidden">Actions</span></th>
        </x-slot:head>
        @foreach ($sample as $row)
            <tr>
                <x-table.row-select :value="$row['ref']" />
                <td data-label="Date">{{ \App\Support\UserTime::formatDate($row['date'].' 00:00:00', 'UTC') }}</td>
                <td data-label="Description"><span class="pmm-cell-title">{{ $row['desc'] }}</span><div class="pmm-cell-sub ref">{{ $row['ref'] }}</div></td>
                <td data-label="Type"><x-txn-type-badge :type="$row['type']" /></td>
                <td data-label="Status"><x-status-badge :status="$row['status']" /></td>
                <td data-label="Amount" class="text-end"><x-money :amount="$row['amount']" :type="$row['type']" /></td>
                <td class="col-actions">
                    <x-dropdown-actions>
                        <x-dropdown-item href="#" icon="icon-eye">View details</x-dropdown-item>
                        <x-dropdown-item href="#" icon="icon-pencil">Edit</x-dropdown-item>
                        <x-dropdown-item divider />
                        <x-dropdown-item modal="gallery-delete" icon="icon-trash-2" :danger="true">Move to Recycle Bin</x-dropdown-item>
                    </x-dropdown-actions>
                </td>
            </tr>
        @endforeach
        <x-slot:footer><x-table.pagination :paginator="$paginator" /></x-slot:footer>
    </x-table>

    <div class="row g-3 mb-3">
        <div class="col-lg-4"><x-section title="Empty state"><x-state kind="empty">Records you add will appear here.<x-slot:action><x-button size="sm" icon="icon-plus">Add record</x-button></x-slot:action></x-state></x-section></div>
        <div class="col-lg-4"><x-section title="No results"><x-state kind="no-results">No records match your search or filters.</x-state></x-section></div>
        <div class="col-lg-4"><x-section title="Loading" body-class="p-0"><x-skeleton :rows="3" /></x-section></div>
    </div>

    <form method="GET" action="#" novalidate>
        <div class="row g-3">
            <div class="col-xl-8">
                <x-section title="Form controls">
                    <div class="row g-3">
                        <x-form.input name="description" label="Description" placeholder="e.g. Weekly groceries" col="col-sm-6" help="Short text shown in lists." />
                        <x-form.currency name="amount" :required="true" col="col-sm-6" />
                        <x-form.input name="occurred_at" type="datetime-local" label="Date and time" :required="true" col="col-sm-6" help="When it happened, in your timezone." />
                        <x-form.input name="occurred_on" type="date" label="Date" col="col-sm-6" />
                        <x-form.input name="email" type="email" label="Email" col="col-sm-6" />
                        <x-form.input name="password" type="password" label="Password" col="col-sm-6" autocomplete="new-password" />
                        <x-form.input name="count" type="number" label="Number" col="col-sm-6" min="1" />
                        <x-form.select name="category" label="Category" :options="['groceries' => 'Groceries', 'rent' => 'Rent and maintenance']" :required="true" col="col-sm-6" />
                        <x-form.textarea name="notes" label="Notes" col="col-12" />
                    </div>
                    <x-segmented name="mode" label="Transaction type" :options="['income' => 'Income', 'expense' => 'Expense', 'transfer' => 'Transfer']" value="expense" />
                    <div class="mt-3">
                        <x-form.check name="is_split" label="Split this transaction" type="switch" />
                        <x-form.check name="direction" label="I lent money" type="radio" value="lent" :checked="true" />
                        <x-form.check name="direction" label="I borrowed money" type="radio" value="borrowed" />
                        <x-form.check name="agree" label="Keep me signed in" />
                    </div>
                </x-section>
            </div>
            <div class="col-xl-4">
                <x-section title="Buttons and feedback">
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <x-button>Primary</x-button>
                        <x-button variant="default">Secondary</x-button>
                        <x-button variant="outline-primary">Outline</x-button>
                        <x-button variant="success" icon="icon-check">Success</x-button>
                        <x-button variant="danger" icon="icon-trash-2">Danger</x-button>
                        <x-button :loading="true">Saving</x-button>
                        <x-button :disabled="true">Disabled</x-button>
                        <x-icon-button icon="icon-pencil" label="Edit record" variant="default" />
                        <x-button-group label="View"><x-button variant="default" size="sm">Month</x-button><x-button variant="default" size="sm">List</x-button></x-button-group>
                        <x-dropdown-actions text="More actions"><x-dropdown-item href="#" icon="icon-files">Duplicate</x-dropdown-item></x-dropdown-actions>
                    </div>
                    <div class="d-flex flex-wrap gap-2 mb-3">
                        <x-badge tone="primary">Primary</x-badge><x-status-badge status="overdue" /><x-status-badge status="upcoming" />
                        <x-tooltip text="Recorded by the server when saved"><x-badge icon="icon-info">system time</x-badge></x-tooltip>
                        <x-spinner size="sm" />
                    </div>
                    <x-alert tone="warning"><strong>Possible duplicate.</strong> A transaction with the same amount exists. You can still save.</x-alert>
                    <x-alert tone="danger" :dismissible="true">Please fix the highlighted fields.</x-alert>
                    <div class="d-flex flex-wrap gap-2">
                        <x-button variant="default" data-bs-toggle="modal" data-bs-target="#gallery-modal">Open dialog</x-button>
                        <x-button variant="outline-danger" data-bs-toggle="modal" data-bs-target="#gallery-purge">Permanent delete</x-button>
                    </div>
                </x-section>
            </div>
        </div>
        <x-form.actions>
            <x-slot:start><x-button variant="outline-danger" icon="icon-trash-2">Move to Recycle Bin</x-button></x-slot:start>
            <x-button variant="default">Cancel</x-button>
            <x-button type="submit" icon="icon-check">Save</x-button>
        </x-form.actions>
    </form>

    <x-slot:drawers>
        <x-modal id="gallery-modal" title="Add contribution">
            <x-form.currency name="contribution" :required="true" />
            <x-slot:footer><x-button variant="default" data-bs-dismiss="modal">Cancel</x-button><x-button>Add</x-button></x-slot:footer>
        </x-modal>
        <x-confirm-modal id="gallery-delete" title="Move to the Recycle Bin?" action="#" method="DELETE" tone="danger" confirm-label="Move to Recycle Bin">You can restore it from the Recycle Bin for 60 days.</x-confirm-modal>
        <x-confirm-modal id="gallery-purge" title="Delete permanently?" action="#" method="DELETE" tone="danger" icon="icon-octagon-x" phrase="DELETE" confirm-label="Delete permanently" note="This cannot be undone.">The selected items will be removed for good.</x-confirm-modal>
        <x-drawer id="gallery-filters" title="Filters">
            <x-form.input name="from" type="date" label="From date" />
            <x-form.input name="to" type="date" label="To date" />
            <x-slot:footer><x-button variant="default" data-bs-dismiss="offcanvas">Close</x-button></x-slot:footer>
        </x-drawer>
    </x-slot:drawers>
</x-layouts.app>
