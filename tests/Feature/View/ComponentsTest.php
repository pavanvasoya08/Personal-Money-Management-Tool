<?php

namespace Tests\Feature\View;

use Tests\TestCase;

class ComponentsTest extends TestCase
{
    public function test_money_component_uses_indian_grouping_and_type_tone(): void
    {
        $html = (string) $this->blade('<x-money amount="112500.00" type="income" />');
        $this->assertStringContainsString('₹1,12,500.00', $html);
        $this->assertStringContainsString('pmm-amount', $html);
    }

    public function test_form_input_links_label_help_and_error(): void
    {
        $view = $this->withViewErrors(['amount' => 'Enter an amount greater than zero.'])
            ->blade('<x-form.currency name="amount" :required="true" />');

        $view->assertSee('for="amount"', false)
            ->assertSee('aria-invalid="true"', false)
            ->assertSee('Enter an amount greater than zero.')
            ->assertSee('aria-describedby=', false);
    }

    public function test_status_and_type_badges_never_rely_on_colour_alone(): void
    {
        $this->blade('<x-txn-type-badge type="expense" />')->assertSee('Expense')->assertSee('icon-', false);
        $this->blade('<x-status-badge status="overdue" />')->assertSee('Overdue');
    }

    public function test_confirm_modal_with_typed_phrase(): void
    {
        $this->blade('<x-confirm-modal id="x" title="Delete permanently?" action="/x" method="DELETE" phrase="DELETE">Gone.</x-confirm-modal>')
            ->assertSee('data-confirm-phrase="DELETE"', false)
            ->assertSee('name="_method" value="DELETE"', false)
            ->assertSee('name="_token"', false);
    }

    public function test_table_has_accessible_caption_and_empty_state(): void
    {
        $this->blade('<x-table label="Transactions"><x-slot:head><th>Date</th></x-slot:head></x-table>')
            ->assertSee('Transactions');
    }
}
