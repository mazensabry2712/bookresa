<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    private const SYSTEM_TRIAL_KEY = 'bookresa_14_day_trial';

    public function up(): void
    {
        $exists = DB::table('plans')
            ->where('metadata->system_key', self::SYSTEM_TRIAL_KEY)
            ->exists();

        if ($exists) {
            return;
        }

        $now = now();

        DB::table('plans')->insert([
            'name' => json_encode([
                'en' => '14-Day Free Trial',
                'ar' => 'تجربة مجانية لمدة 14 يومًا',
            ], JSON_UNESCAPED_UNICODE),
            'description' => json_encode([
                'en' => 'A full 14-day trial of BookResa for a newly activated workspace.',
                'ar' => 'تجربة كاملة لنظام BookResa لمدة 14 يومًا لمساحة العمل الجديدة بعد تفعيلها.',
            ], JSON_UNESCAPED_UNICODE),
            'price_minor' => 0,
            'currency' => 'EGP',
            'billing_period' => 'monthly',
            'included_customer_limit' => 100000,
            'additional_customer_price_minor' => 0,
            'trial_days' => 14,
            'is_active' => true,
            'metadata' => json_encode([
                'system_key' => self::SYSTEM_TRIAL_KEY,
                'managed_by' => 'system',
                'created_by_migration' => '2026_12_03_000001',
            ], JSON_UNESCAPED_UNICODE),
            'created_at' => $now,
            'updated_at' => $now,
        ]);
    }

    public function down(): void
    {
        $planId = DB::table('plans')
            ->where('metadata->system_key', self::SYSTEM_TRIAL_KEY)
            ->where('metadata->created_by_migration', '2026_12_03_000001')
            ->value('id');

        if ($planId === null) {
            return;
        }

        if (DB::table('subscriptions')->where('plan_id', $planId)->exists()) {
            return;
        }

        DB::table('plan_modules')->where('plan_id', $planId)->delete();
        DB::table('plans')->where('id', $planId)->delete();
    }
};
