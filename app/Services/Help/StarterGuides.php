<?php

namespace App\Services\Help;

use App\Models\HelpArticle;
use App\Models\HelpCategory;
use App\Services\Logging\AuditLogger;
use App\Support\RichText;
use Illuminate\Support\Facades\DB;

/**
 * The starter Help & Guides content (application content, no personal or financial data), installed by
 * `php artisan pmm:help-guides`. It only adds categories and articles whose slug does not exist yet, so the Super
 * Admin's edits are never overwritten and running it again changes nothing. Each guide has a module permission so
 * readers see only guides for modules they can use; the examples are fictional.
 */
final class StarterGuides
{
    /** slug => [name, sort] */
    public const CATEGORIES = [
        'getting-started' => ['Getting started', 10],
        'money-in-and-out' => ['Money in and out', 20],
        'planning' => ['Planning', 30],
        'obligations' => ['Loans, EMI and bills', 40],
        'reports' => ['Reports and reviews', 50],
        'notes-and-reminders' => ['Notes, documents and reminders', 60],
        'account-and-data' => ['Your account and data', 70],
    ];

    public function __construct(private readonly AuditLogger $audit) {}

    /** @return array{categories: int, articles: int} */
    public function install(): array
    {
        $added = ['categories' => 0, 'articles' => 0];
        DB::transaction(function () use (&$added): void {
            $categories = [];
            foreach (self::CATEGORIES as $slug => [$name, $sort]) {
                $category = HelpCategory::query()->where('slug', $slug)->first();
                if ($category === null) {
                    $category = new HelpCategory(['name' => $name, 'slug' => $slug, 'sort_order' => $sort, 'is_visible' => true]);
                    $category->save();
                    $added['categories']++;
                }
                $categories[$slug] = $category->getKey();
            }
            $now = now('UTC');
            $articles = [];
            foreach (self::articles() as $slug => $a) {
                $existing = HelpArticle::query()->where('slug', $slug)->value('id');
                if ($existing !== null) {
                    $articles[$slug] = $existing;

                    continue;
                }
                $body = RichText::clean($a['body'], 'help');
                $article = new HelpArticle([
                    'help_category_id' => $categories[$a['category']], 'title' => $a['title'], 'slug' => $slug, 'summary' => $a['summary'],
                    'body_html' => $body['html'], 'body_text' => $body['text'], 'required_permission_key' => $a['permission'],
                    'status' => 'published', 'published_at' => $now, 'content_updated_at' => $now,
                ]);
                $article->save();
                $articles[$slug] = $article->getKey();
                $added['articles']++;
                foreach ($a['related'] as $related) {
                    if (isset($articles[$related])) {
                        DB::table('help_article_links')->insertOrIgnore([
                            ['help_article_id' => $article->getKey(), 'related_article_id' => $articles[$related], 'created_at' => $now, 'updated_at' => $now],
                            ['help_article_id' => $articles[$related], 'related_article_id' => $article->getKey(), 'created_at' => $now, 'updated_at' => $now],
                        ]);
                    }
                }
            }
            if ($added['articles'] + $added['categories'] > 0) {
                $this->audit->log('help.guides_installed', null, null, 'help', $added);
            }
        });

        return $added;
    }

    /** @return array<string, array{category: string, title: string, summary: string, permission: ?string, related: list<string>, body: string}> */
    public static function articles(): array
    {
        $guide = fn (string $category, string $title, string $summary, ?string $permission, array $related, string $body) => compact('category', 'title', 'summary', 'permission', 'related', 'body');

        return [
            'dashboard' => $guide('getting-started', 'Your dashboard', 'What the dashboard shows and where each figure comes from.', 'dashboard.view', [], <<<'HTML'
<p>The dashboard is your starting point. Every figure on it is calculated from your <strong>completed</strong> transactions, in Indian Rupees, in your own timezone.</p>
<h2>What you see</h2>
<ul><li><strong>This month</strong>: income, expenses and savings so far.</li><li><strong>Balances</strong>: your bank and cash accounts and card outstanding.</li><li><strong>Net Worth (Tracked Accounts)</strong>: what you own minus what you owe, from the accounts and loans you track here.</li><li><strong>Notifications</strong>: budget alerts, goals reached and payment reminders.</li></ul>
<h2>Tips</h2>
<ul><li>Pending transactions are not counted until you mark them completed.</li><li>Use the period selector on Reports for any other period.</li></ul>
<h2>Common mistakes</h2>
<ul><li>Recording a card bill payment as an expense. It is a <em>transfer</em> to the card: the purchases were already counted.</li></ul>
HTML),
            'accounts-and-cards' => $guide('getting-started', 'Accounts and cards', 'Add bank and cash accounts, credit, debit and prepaid cards.', 'accounts.view', ['recording-transactions'], <<<'HTML'
<h2>Steps</h2>
<ol><li>Open <strong>Accounts</strong> and choose <strong>Add account</strong>.</li><li>Enter the name, the opening balance and the date of that balance.</li><li>For a card, open <strong>Cards</strong>, choose the type and, for a credit card, the credit limit, statement day and payment due day.</li></ol>
<p>Only the last four digits of an account or card number are kept.</p>
<h2>Example</h2>
<p>A savings account opened with ₹50,000.00, a salary of ₹80,000.00 and rent of ₹25,000.00 shows a balance of ₹1,05,000.00.</p>
<h2>FAQ</h2>
<p><strong>Can I delete an account that has transactions?</strong> No. Close it instead; its history stays and net worth does not change.</p>
HTML),
            'recording-transactions' => $guide('money-in-and-out', 'Recording transactions', 'Income, expenses, transfers, refunds and splits.', 'transactions.view', ['accounts-and-cards', 'categories-and-payees'], <<<'HTML'
<h2>Steps</h2>
<ol><li>Choose <strong>Add transaction</strong>.</li><li>Pick the type: income, expense, transfer or refund.</li><li>Enter the amount, the date and time, the account or card and a category.</li><li>Save. Balances update at once.</li></ol>
<h2>Splits and refunds</h2>
<ul><li>Split one bill across several categories; the parts must add up to the total.</li><li>A refund points to the original expense and reduces expenses in the month the refund happened.</li></ul>
<h2>Common mistakes</h2>
<ul><li>Recording money moved between your own accounts as income and expense. Use a <em>transfer</em>.</li></ul>
HTML),
            'categories-and-payees' => $guide('money-in-and-out', 'Categories, payees and payers', 'Organise spending and name who you pay or receive money from.', 'categories.view', ['recording-transactions'], <<<'HTML'
<p>Categories group your income and expenses; subcategories add detail. Payees and payers are the people and organisations on your transactions.</p>
<h2>Tips</h2>
<ul><li>Keep a short list of categories: reports are easier to read.</li><li>A category in use cannot be deleted; move its transactions first.</li></ul>
HTML),
            'budgets-and-goals' => $guide('planning', 'Budgets and goals', 'Set spending limits and save towards targets.', 'budgets.view', [], <<<'HTML'
<h2>Budgets</h2>
<p>Choose categories and a limit for each period. You get a dashboard notification when spending reaches the alert threshold.</p>
<h2>Goals</h2>
<p>Set a target amount and, optionally, a target date. Adding money to a goal earmarks it; it is not an expense.</p>
<h2>Example</h2>
<p>A ₹12,000.00 groceries budget with ₹10,000.00 spent shows ₹2,000.00 remaining and 83.3% used.</p>
HTML),
            'lending-borrowing-and-emi' => $guide('obligations', 'Lending, borrowing and EMI', 'Track money lent and borrowed, loans and their installments.', 'loans.view', ['reminders'], <<<'HTML'
<h2>Steps</h2>
<ol><li>Record money lent or borrowed with the person, the amount and an optional due date.</li><li>Record each repayment as it happens; the remaining amount updates.</li><li>For a loan with installments, add an EMI plan; the schedule is calculated for you.</li></ol>
<h2>Tips</h2>
<ul><li>Only interest and fees count as income or expense. Principal changes what is owed.</li><li>You get payment reminders before each due date.</li></ul>
HTML),
            'subscriptions-and-recurring' => $guide('obligations', 'Subscriptions and recurring transactions', 'Renewals and regular entries you confirm yourself.', 'subscriptions.view', ['reminders'], <<<'HTML'
<p>A subscription opens a charge each billing cycle. Record the payment when it happens; nothing is paid automatically.</p>
<p>A recurring transaction waits for you on its date: confirm it to record the transaction, or skip it.</p>
<h2>Common mistakes</h2>
<ul><li>Expecting a renewal to appear as an expense by itself. Record the payment to count it.</li></ul>
HTML),
            'reports-and-exports' => $guide('reports', 'Reports and exports', 'Smart reports, comparisons and downloading them.', 'reports.view', ['snapshots-and-what-if'], <<<'HTML'
<h2>Steps</h2>
<ol><li>Open <strong>Reports</strong> and choose a period: month, quarter, financial year, calendar year or custom.</li><li>Break the figures down by category, account, payee or payment method.</li><li>Choose <strong>Export</strong> for CSV, Excel or PDF. The file is prepared in the background; you are notified when it is ready.</li></ol>
<h2>FAQ</h2>
<p><strong>How long can I download an export?</strong> For a limited time, then the file is removed. You can export again at any time.</p>
HTML),
            'snapshots-and-what-if' => $guide('reports', 'Snapshots and the What If simulator', 'Frozen monthly figures and trying out changes safely.', 'snapshots.view', ['reports-and-exports'], <<<'HTML'
<p>Each month's figures are frozen as a snapshot on the 5th of the next month, so you have time to correct last month's entries first. Until then you see Live Data.</p>
<p>The What If simulator projects your savings with changes you try, such as a higher income or a loan prepayment. It never changes your real records.</p>
HTML),
            'notes-and-documents' => $guide('notes-and-reminders', 'Notes and documents', 'Private notes and files: receipts, statements, agreements.', 'notes.view', ['reminders'], <<<'HTML'
<h2>Notes</h2>
<ol><li>Open <strong>Notes</strong> and choose <strong>Add note</strong>.</li><li>Write with headings, lists and links; add a category and tags.</li><li>Link the note to a transaction, goal, loan, EMI plan or account by its reference, for example TXN-000012.</li><li>Pin important notes to keep them on top.</li></ol>
<h2>Documents</h2>
<p>Upload PDF, JPEG, PNG or WebP files to the Financial Documents library, or attach them to a transaction, loan, EMI plan, subscription, account, card, goal or note. Files are private and only you can download them.</p>
<h2>Tips</h2>
<ul><li>Deleting moves a note or file to the Recycle Bin; you can restore it.</li><li>Deleting a record permanently also removes the files attached to it.</li></ul>
HTML),
            'reminders' => $guide('notes-and-reminders', 'Reminders', 'Payment reminders, overdue follow-ups and your own reminders.', 'reminders.view', ['notes-and-documents'], <<<'HTML'
<p>Reminders are created for you for EMI installments, subscription renewals, lending and borrowing due dates, credit card bills and recurring transactions. You can also add your own.</p>
<h2>When they arrive</h2>
<ul><li><strong>Upcoming</strong>: a few days before the due date.</li><li><strong>Due today</strong>: on the due date.</li><li><strong>Overdue</strong>: the day after, then again every few days until the payment is recorded.</li></ul>
<p>Each one appears in your notifications and is emailed to you. A reminder stops by itself once the payment is recorded.</p>
<h2>Timing</h2>
<p>Set your usual timing in <strong>Preferences</strong>. A single reminder can have its own timing, which wins over your usual setting.</p>
HTML),
            'recycle-bin' => $guide('account-and-data', 'Recycle Bin', 'Bring back deleted records, or delete them for good.', 'recycle_bin.view', ['activity-and-history'], <<<'HTML'
<p>When you delete a transaction, account, card, budget, goal, loan, note, document or any other record, it moves to the <strong>Recycle Bin</strong>. It no longer counts in balances, reports or budgets.</p>
<h2>Steps</h2>
<ol><li>Open <strong>Recycle Bin</strong> from the menu.</li><li>Filter by module or by the date you deleted it, or search by name or reference.</li><li>Choose <strong>Restore</strong> to bring a record back with its entries, or <strong>Delete permanently</strong>.</li><li>Select several records, or <strong>Select all</strong>, to restore or delete them together. Deleting several needs you to type DELETE.</li></ol>
<h2>Good to know</h2>
<ul><li>Records stay for 60 days, then they are deleted permanently by themselves. Each row shows the date.</li><li>A record that needs something still in the Recycle Bin (a transaction on a deleted account, for example) cannot come back first: restore the account, then the transaction.</li><li>Permanent deletion also removes the files and note links of the record. Its reference number is never used again.</li><li>Monthly snapshots keep their totals; the deleted record's own line is removed from them.</li></ul>
HTML),
            'activity-and-history' => $guide('account-and-data', 'Activity log and sign-in history', 'See what changed in your account, and where you signed in.', 'my_activity.view', ['recycle-bin'], <<<'HTML'
<p>Under <strong>My account</strong>, <strong>My activity</strong> lists what you did: records added, changed, deleted and restored, exports, downloads and security changes. <strong>Login history</strong> lists your sign-ins, sign-outs and failed attempts.</p>
<h2>Tips</h2>
<ul><li>Filter by area, result and dates, or search for a reference such as TXN-000012.</li><li>Only which fields changed is kept, never the amounts or text you typed.</li><li>Choose <strong>Export</strong> for a CSV, Excel or PDF copy.</li><li>Activity is kept for 5 years and sign-in history for 2 years.</li></ul>
<h2>FAQ</h2>
<p><strong>Can an administrator see my activity?</strong> Administrators see only account and security events (for example a sign-in or an export) with the time, never your financial records, amounts or descriptions.</p>
HTML),
            // Product review (owner-approved, HELP-001): eight more guides.
            'first-steps' => $guide('getting-started', 'First steps', 'Set up your money in four short steps.', null, ['accounts-and-cards', 'recording-transactions'], <<<'HTML'
<p>You can start using the app in a few minutes. Only the first two steps are needed; the rest can wait.</p>
<h2>Steps</h2>
<ol><li><strong>Add an account.</strong> Open <strong>Accounts</strong>, choose <strong>Add account</strong>, and enter its balance on a start date (for example today's balance in your bank app). Transactions are recorded from that date.</li><li><strong>Record your first income or expense.</strong> Use <strong>+ Add</strong> at the top of any page.</li><li><strong>Add a credit card</strong>, if you use one, under <strong>Cards</strong>.</li><li><strong>Set a budget or a goal</strong> under <strong>Planning</strong>, when you are ready.</li></ol>
<p>The dashboard shows a <strong>Start here</strong> card until the first two steps are done.</p>
<h2>Tips</h2>
<ul><li>Money moved between your own accounts is a <strong>transfer</strong>, never income or expense.</li><li>Not sure about a word? See the <strong>Glossary</strong>.</li><li>Have a CSV statement from your bank? Use <strong>Import CSV</strong> on Transactions: you check and tick every row before anything is saved.</li></ul>
HTML),
            'credit-cards' => $guide('money-in-and-out', 'Credit cards: spends and paying the bill', 'Record card purchases, refunds and bill payments correctly.', 'cards.view', ['accounts-and-cards', 'recording-transactions'], <<<'HTML'
<h2>Purchases</h2>
<p>Record a card purchase as an <strong>expense</strong> paid from the card. The card's <strong>outstanding</strong> (what you owe on it) goes up, and the purchase counts as an expense in that month.</p>
<h2>Paying the bill</h2>
<ol><li>Open the card and choose <strong>Pay bill</strong>.</li><li>The card is already chosen as <em>To</em>. Pick the bank account you paid from and enter the amount.</li><li>Save. The bank balance and the card outstanding both go down.</li></ol>
<p>Paying the bill is a <strong>transfer</strong>: the purchases were already counted as expenses, so the payment is not counted again.</p>
<h2>Refunds</h2>
<p>Open the original expense and choose <strong>Record a refund</strong>. The refund lowers the outstanding and your expenses for the month the refund arrived.</p>
<h2>Good to know</h2>
<ul><li><strong>Available credit</strong> = credit limit − outstanding.</li><li>Set the <strong>payment due day</strong> to get a bill reminder and see the next due date on the card.</li></ul>
HTML),
            'reconciliation' => $guide('money-in-and-out', 'Reconciliation', 'Check your records against a bank or card statement.', 'reconciliation.view', ['accounts-and-cards'], <<<'HTML'
<p>Reconciling means comparing your entries with a statement from your bank or card company, so you know your records are complete.</p>
<h2>Steps</h2>
<ol><li>Open the account or card and choose <strong>Reconcile</strong>.</li><li>Enter the statement date and the closing balance printed on the statement.</li><li>Tick each entry that appears on the statement. The difference shows what is still missing.</li><li>When the difference is ₹0.00, complete it.</li></ol>
<h2>If it does not match</h2>
<ul><li>Look for an entry you forgot, recorded twice, or with the wrong amount or date.</li><li>Pending entries are not counted until they are completed.</li></ul>
HTML),
            'net-worth' => $guide('planning', 'Net worth (tracked accounts)', 'What you own minus what you owe, from what you track here.', 'net_worth.view', ['accounts-and-cards'], <<<'HTML'
<p><strong>Net worth (tracked accounts)</strong> = assets − liabilities, using only the accounts, cards, loans and EMI plans you record in this app. Property, investments and anything else you do not track here are not included.</p>
<h2>What counts</h2>
<ul><li><strong>Assets</strong>: bank and cash balances, prepaid card balances, and money you lent that is still to come back (receivables).</li><li><strong>Liabilities</strong>: credit card outstanding, money you borrowed that is still to repay (payables), and the principal left on EMI plans.</li></ul>
<h2>Example</h2>
<p>Bank ₹30,000.00 + cash ₹1,500.00 − card outstanding ₹2,500.00 = net worth ₹29,000.00.</p>
<p>An account you mark as not included in net worth is left out.</p>
HTML),
            'financial-calendar' => $guide('planning', 'Financial calendar', 'Your transactions and the dates coming up, month by month.', 'calendar.view', [], <<<'HTML'
<p>The calendar shows each day's completed transactions and the dates to watch: EMI installments, subscription renewals, recurring entries, loan dates, goal target dates and card due days.</p>
<h2>Labels</h2>
<ul><li><strong>Overdue</strong>: the date has passed and it is not recorded yet.</li><li><strong>Due</strong>: today.</li><li><strong>Expected</strong>: coming up; the amount is an estimate until you record it.</li><li><strong>Done</strong> or <strong>Skipped</strong>: already handled.</li></ul>
<p>On a phone, the calendar shows as a list of days.</p>
HTML),
            'search-and-app' => $guide('getting-started', 'Search and installing the app', 'Find any record fast, and add the app to your phone or computer.', 'search.view', [], <<<'HTML'
<h2>Search</h2>
<ul><li>Type in the search box at the top: a description, a name, or a reference such as <strong>TXN-000012</strong>.</li><li>Results are grouped by type, and only your own records are searched.</li><li>Records in the Recycle Bin are not searched; use the Recycle Bin's own search.</li></ul>
<h2>Install the app</h2>
<ul><li><strong>Computer (Chrome or Edge)</strong>: choose <strong>Install</strong> in the address bar.</li><li><strong>Android (Chrome)</strong>: menu ⋮ → <strong>Add to Home screen</strong> or <strong>Install app</strong>.</li><li><strong>iPhone (Safari)</strong>: Share → <strong>Add to Home Screen</strong>.</li></ul>
<p>The app needs a connection to show your records. Nothing private is stored on the device, and nothing is saved while you are offline.</p>
HTML),
            'security-and-sign-in' => $guide('account-and-data', 'Password, sign-in codes and security', 'Keep your account safe.', null, ['activity-and-history'], <<<'HTML'
<h2>Good habits</h2>
<ul><li>Use a long password that you do not use anywhere else.</li><li>Turn on <strong>two-step verification</strong>: after your password, a code is sent to your email. Never share a code with anyone.</li><li>Sign out on a shared computer. After you sign out, the browser keeps no copy of your pages.</li></ul>
<h2>Where to look</h2>
<ul><li><strong>My account → Password and security</strong>: change your password, turn two-step verification on or off, and see your signed-in devices.</li><li><strong>My activity log</strong> and <strong>sign-in history</strong>: check for anything you did not do.</li></ul>
<p>If you see a sign-in you do not recognise, change your password at once.</p>
HTML),
            'glossary' => $guide('getting-started', 'Glossary of terms', 'Plain-English meanings of the money words used in the app.', null, ['first-steps'], <<<'HTML'
<ul><li><strong>Opening balance</strong>: What an account held on the day you started tracking it.</li><li><strong>Current balance</strong>: Opening balance plus completed money in, minus completed money out.</li><li><strong>Outstanding</strong>: What you owe on a credit card right now.</li><li><strong>Available credit</strong>: Credit limit minus outstanding: how much more you can spend on the card.</li><li><strong>Credit used</strong>: Outstanding as a share of the credit limit.</li><li><strong>Pending</strong>: An entry that has not happened yet. It changes no balance or total until you mark it completed.</li><li><strong>Transfer</strong>: Money moved between your own accounts or cards. Never income or expense.</li><li><strong>Refund</strong>: Money returned for an expense. It lowers expenses in the month it arrives.</li><li><strong>Receivable</strong>: Money others owe you (money you lent).</li><li><strong>Payable</strong>: Money you owe others (money you borrowed).</li><li><strong>Principal</strong>: The amount lent or borrowed, without interest.</li><li><strong>Interest</strong>: The extra paid for borrowing. Only interest and fees count as expense on a loan or EMI.</li><li><strong>Write-off</strong>: You stopped expecting money you lent to come back.</li><li><strong>Reconciliation</strong>: Checking your entries against a bank or card statement.</li><li><strong>Financial year</strong>: A 12-month year for your reports, usually April to March in India. Set it in Preferences.</li><li><strong>Net worth (tracked accounts)</strong>: What you own minus what you owe, using only what you track here.</li><li><strong>Live data</strong>: Figures worked out now from your current records.</li><li><strong>Frozen snapshot</strong>: A month's figures saved as they were, so later edits do not change them.</li><li><strong>Budget used</strong>: Spending so far as a share of the budget limit.</li><li><strong>Correction history</strong>: The record of what was changed on an entry, by whom and when.</li></ul>
HTML),
        ];
    }
}
