<?php

namespace Database\Seeders\Reference;

use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

/** The nine approved payment methods. A renamed or deactivated method is never reset. */
class PaymentMethodSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();
        DB::table('payment_methods')->insertOrIgnore(array_map(
            fn (array $method): array => $method + ['is_active' => true, 'created_at' => $now, 'updated_at' => $now],
            Catalogue::paymentMethods(),
        ));
    }
}
