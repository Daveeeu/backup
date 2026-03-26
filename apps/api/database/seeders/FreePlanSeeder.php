<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

class FreePlanSeeder extends Seeder
{
    public function run(): void
    {
        $plan = config('subscriptions.plans.free', []);

        Plan::query()->updateOrCreate(
            ['code' => Plan::CODE_FREE],
            [
                'name' => $plan['name'] ?? 'Free',
                'description' => $plan['description'] ?? 'Starter workspace plan for onboarding and low-volume usage.',
                'currency' => $plan['currency'] ?? 'USD',
                'price_monthly_amount' => $plan['price_monthly_amount'] ?? 0,
                'limits' => $plan['limits'] ?? [],
                'is_active' => true,
                'sort_order' => 10,
            ],
        );
    }
}
