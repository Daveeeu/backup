<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

class SubscriptionPlanSeeder extends Seeder
{
    public function run(): void
    {
        $plans = config('subscriptions.plans', []);
        $sortOrder = 10;

        foreach ($plans as $code => $plan) {
            Plan::query()->updateOrCreate(
                ['code' => (string) $code],
                [
                    'name' => $plan['name'] ?? ucfirst((string) $code),
                    'description' => $plan['description'] ?? null,
                    'currency' => $plan['currency'] ?? 'USD',
                    'price_monthly_amount' => $plan['price_monthly_amount'] ?? 0,
                    'features' => $plan['features'] ?? [],
                    'limits' => $plan['limits'] ?? [],
                    'is_active' => true,
                    'sort_order' => $sortOrder,
                ],
            );

            $sortOrder += 10;
        }
    }
}
