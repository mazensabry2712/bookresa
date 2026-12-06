<?php

use App\Domain\Tenant\Models\Tenant;
use App\Domain\Tenant\Services\CurrentTenant;

return [
    'name' => env('BOOKRESA_NAME', 'BookResa'),

    'seo' => [
        'canonical_url' => env('BOOKRESA_CANONICAL_URL', 'https://bookresa.com'),
    ],

    'super_admin' => [
        'email' => env('BOOKRESA_SUPER_ADMIN_EMAIL', ''),
        'password' => env('BOOKRESA_SUPER_ADMIN_PASSWORD', ''),
    ],

    'locales' => [
        'ar',
        'en',
    ],

    'default_locale' => env('BOOKRESA_DEFAULT_LOCALE', 'ar'),

    'fallback_locale' => env('BOOKRESA_FALLBACK_LOCALE', 'en'),

    'themes' => [
        'light',
        'dark',
        'system',
    ],

    'default_theme' => env('BOOKRESA_DEFAULT_THEME', 'system'),

    'booking' => [
        'slot_interval_minutes' => (int) env('BOOKRESA_BOOKING_SLOT_INTERVAL', 15),
    ],

    'operations' => [
        'backup_path' => env(
            'BOOKRESA_BACKUP_PATH',
            dirname(dirname(dirname(base_path()))).DIRECTORY_SEPARATOR.'bookresa-backups',
        ),
    ],

    'payments' => [
        'default_provider' => env('BOOKRESA_PAYMENT_PROVIDER', 'kashier'),
        'kashier' => [
            'mode' => env('KASHIER_MODE', 'test'),
            'base_url' => env('KASHIER_BASE_URL', 'https://test-api.kashier.io'),
            'merchant_id' => env('KASHIER_MERCHANT_ID'),
            'api_key' => env('KASHIER_API_KEY'),
            'secret_key' => env('KASHIER_SECRET_KEY'),
            'merchant_redirect' => env('KASHIER_MERCHANT_REDIRECT'),
            'server_webhook' => env('KASHIER_SERVER_WEBHOOK'),
            'max_failure_attempts' => (int) env('KASHIER_MAX_FAILURE_ATTEMPTS', 3),
            'allowed_methods' => env('KASHIER_ALLOWED_METHODS', 'card,wallet'),
            'display' => env('KASHIER_DISPLAY', 'en'),
            'expire_minutes' => (int) env('KASHIER_EXPIRE_MINUTES', 30),
            'enable_3ds' => (bool) env('KASHIER_ENABLE_3DS', true),
        ],
    ],

    'modules' => [
        'core' => [
            'appointments',
            'calendar',
            'customers',
            'services',
            'staff',
            'notifications',
        ],
    ],

    'rbac' => [
        'permissions' => [
            'business.view',
            'business.update',
            'services.view',
            'services.create',
            'services.update',
            'services.delete',
            'staff.view',
            'staff.manage',
            'customers.view',
            'customers.create',
            'customers.update',
            'bookings.view',
            'bookings.create',
            'bookings.update',
            'bookings.cancel',
            'bookings.complete',
            'calendar.view',
            'billing.view',
            'subscription.manage',
            'settings.manage',
            'reports.view',
            'notifications.view',
            'support.view',
            'support.create',
            'support.reply',
            'whatsapp.inbox.view',
            'whatsapp.inbox.reply',
        ],

        'roles' => [
            'owner' => [
                'business.view',
                'business.update',
                'services.view',
                'services.create',
                'services.update',
                'services.delete',
                'staff.view',
                'staff.manage',
                'customers.view',
                'customers.create',
                'customers.update',
                'bookings.view',
                'bookings.create',
                'bookings.update',
                'bookings.cancel',
                'bookings.complete',
                'calendar.view',
                'billing.view',
                'subscription.manage',
                'settings.manage',
                'reports.view',
                'notifications.view',
                'support.view',
                'support.create',
                'support.reply',
                'whatsapp.inbox.view',
                'whatsapp.inbox.reply',
            ],
            'manager' => [
                'business.view',
                'business.update',
                'services.view',
                'services.create',
                'services.update',
                'services.delete',
                'staff.view',
                'staff.manage',
                'customers.view',
                'customers.create',
                'customers.update',
                'bookings.view',
                'bookings.create',
                'bookings.update',
                'bookings.cancel',
                'bookings.complete',
                'calendar.view',
                'settings.manage',
                'reports.view',
                'notifications.view',
                'support.view',
                'support.create',
                'support.reply',
                'whatsapp.inbox.view',
                'whatsapp.inbox.reply',
            ],
            'receptionist' => [
                'business.view',
                'customers.view',
                'customers.create',
                'customers.update',
                'bookings.view',
                'bookings.create',
                'bookings.update',
                'bookings.cancel',
                'calendar.view',
                'notifications.view',
                'support.view',
                'support.create',
                'support.reply',
                'whatsapp.inbox.view',
                'whatsapp.inbox.reply',
            ],
            'staff' => [
                'business.view',
                'bookings.view',
                'bookings.update',
                'bookings.complete',
                'calendar.view',
                'notifications.view',
                'support.view',
            ],
            'demo_viewer' => [
                'business.view',
                'services.view',
                'staff.view',
                'customers.view',
                'bookings.view',
                'calendar.view',
                'reports.view',
                'notifications.view',
            ],
        ],
    ],

    'tenant' => [
        'model' => Tenant::class,
        'context' => CurrentTenant::class,
    ],
];
