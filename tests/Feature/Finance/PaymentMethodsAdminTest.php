<?php

namespace Tests\Feature\Finance;

use App\Models\PaymentMethod;
use App\Services\Finance\TransactionManager;
use Illuminate\Support\Facades\DB;
use Tests\Concerns\FinanceFixtures;
use Tests\DatabaseTestCase;

/** The system payment-method list (admin.payment_methods.manage): audited, never deleted while in use. */
class PaymentMethodsAdminTest extends DatabaseTestCase
{
    use FinanceFixtures;

    public function test_the_super_admin_adds_renames_reorders_and_deactivates(): void
    {
        $super = $this->makeUser('super_admin');
        $this->actingAs($super)->get('/admin/payment-methods')->assertOk()->assertSee('UPI');

        $this->actingAs($super)->post('/admin/payment-methods', ['name' => 'Fixture Voucher'])->assertRedirect();
        $method = PaymentMethod::query()->where('name', 'Fixture Voucher')->sole();
        $this->assertSame('fixture_voucher', $method->code);
        $this->actingAs($super)->post('/admin/payment-methods', ['name' => 'Fixture Voucher'])->assertSessionHasErrors('name', null, 'create');

        $this->actingAs($super)->put('/admin/payment-methods/'.$method->id, ['name' => 'Fixture Gift Voucher', 'sort_order' => '5', 'is_active' => '0'])->assertRedirect();
        $method->refresh();
        $this->assertSame('Fixture Gift Voucher', $method->name);
        $this->assertSame(5, $method->sort_order);
        $this->assertFalse($method->is_active);
        $this->assertDatabaseHas('audit_logs', ['event' => 'payment_method.created', 'record_reference' => 'fixture_voucher']);
        $this->assertDatabaseHas('audit_logs', ['event' => 'payment_method.updated', 'record_reference' => 'fixture_voucher']);
    }

    public function test_a_method_in_use_is_never_deleted_and_inactive_methods_are_not_offered(): void
    {
        $super = $this->makeUser('super_admin');
        $user = $this->makeUser();
        $a = $this->cash($user, '100.00');
        $upi = PaymentMethod::query()->where('code', 'upi')->sole();
        app(TransactionManager::class)->create($user, ['type' => 'expense', 'status' => 'completed', 'occurred_at' => '2026-05-10T10:00', 'amount' => '5',
            'holding' => 'account:'.$a->id, 'category_id' => $this->category($user)->id, 'payment_method_id' => $upi->id]);

        $this->actingAs($super)->delete('/admin/payment-methods/'.$upi->id)->assertRedirect();
        $this->assertDatabaseHas('payment_methods', ['id' => $upi->id]);
        $this->actingAs($super)->get('/admin/payment-methods')->assertOk()->assertDontSee('₹5.00')->assertDontSee($a->name);

        $this->actingAs($super)->put('/admin/payment-methods/'.$upi->id, ['name' => $upi->name, 'sort_order' => $upi->sort_order, 'is_active' => '0'])->assertRedirect();
        $this->assertFalse($upi->refresh()->is_active);
        // Another person signs in (AuthenticateSession ends a session that belonged to someone else).
        $this->flushSession();
        $this->actingAs($user)->post('/my/transactions', ['type' => 'expense', 'status' => 'completed', 'occurred_at' => '2026-05-10T11:00', 'amount' => '5',
            'holding' => 'account:'.$a->id, 'category_id' => $this->category($user, 'expense', 'Fixture Other')->id, 'payment_method_id' => $upi->id])->assertSessionHasErrors('payment_method_id');

        $unused = PaymentMethod::query()->where('code', 'cheque')->sole();
        $this->flushSession();
        $this->actingAs($super)->delete('/admin/payment-methods/'.$unused->id)->assertRedirect();
        $this->assertDatabaseMissing('payment_methods', ['id' => $unused->id]);
        $this->assertSame(0, DB::table('audit_logs')->where('event', 'like', 'payment_method.%')->where('metadata', 'like', '%amount%')->count());
    }

    public function test_regular_users_cannot_manage_the_list(): void
    {
        $user = $this->makeUser();
        $this->actingAs($user)->get('/admin/payment-methods')->assertForbidden();
        $this->actingAs($user)->post('/admin/payment-methods', ['name' => 'Nope'])->assertForbidden();
        $this->assertDatabaseMissing('payment_methods', ['name' => 'Nope']);
    }
}
