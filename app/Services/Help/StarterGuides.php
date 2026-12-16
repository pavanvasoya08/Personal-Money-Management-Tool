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
        ];
    }
}
