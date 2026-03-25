<?php

namespace Database\Seeders;

use App\Models\Plan;
use Illuminate\Database\Seeder;

class FreePlanSeeder extends Seeder
{
    public function run(): void
    {
        Plan::query()->updateOrCreate(
            ['code' => Plan::CODE_FREE],
            [
                'name' => 'Free',
                'description' => 'Starter workspace plan for onboarding and low-volume usage.',
                'currency' => 'USD',
                'price_monthly_amount' => 0,
                'limits' => [
                    'members' => 3,
                    'agents' => 2,
                    'backup_sources' => 5,
                    'retention_days' => 7,
                ],
                'is_active' => true,
                'sort_order' => 10,
            ],
        );
    }
}
