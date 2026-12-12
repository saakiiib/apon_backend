<?php
return [
    'admin_brand' => env('APON_ADMIN_BRAND', 'HealthOS'),
    // Invite-only staging by default. Public registration awaits email verification and legal review.
    'share_pilot' => env('APON_SHARE_PILOT', false),
    'care_pilot' => env('APON_CARE_PILOT', false),
    'staging_signup' => env('APON_STAGING_SIGNUP', false),
    'plans' => [
        ['id' => 'basic', 'name' => 'Basic', 'monthly_bdt' => 0, 'annual_bdt' => 0, 'features' => ['personal_reminders', 'dose_history', 'dose_corrections', 'local_export', 'stock_tracking', 'refill_alerts']],
        ['id' => 'premium', 'name' => 'Premium', 'monthly_bdt' => 149, 'annual_bdt' => 1499, 'features' => ['basic', 'family_profiles', 'document_vault', 'health_diary', 'appointments', 'caregiver_access', 'reports', 'sync']],
    ],
    'premium_checkout_enabled' => false,
    'pharmacy_orders_enabled' => false,
];
