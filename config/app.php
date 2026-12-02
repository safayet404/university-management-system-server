<?php

return [

    /*
    |--------------------------------------------------------------------------
    | Application Name
    |--------------------------------------------------------------------------
    |
    | This value is the name of your application, which will be used when the
    | framework needs to place the application's name in a notification or
    | other UI elements where an application name needs to be displayed.
    |
    */

    'name' => env('APP_NAME', 'Laravel'),

    /*
    |--------------------------------------------------------------------------
    | Application Environment
    |--------------------------------------------------------------------------
    |
    | This value determines the "environment" your application is currently
    | running in. This may determine how you prefer to configure various
    | services the application utilizes. Set this in your ".env" file.
    |
    */

    'env' => env('APP_ENV', 'production'),

    /*
    |--------------------------------------------------------------------------
    | Application Debug Mode
    |--------------------------------------------------------------------------
    |
    | When your application is in debug mode, detailed error messages with
    | stack traces will be shown on every error that occurs within your
    | application. If disabled, a simple generic error page is shown.
    |
    */

    'debug' => (bool) env('APP_DEBUG', false),

    /*
    |--------------------------------------------------------------------------
    | Application URL
    |--------------------------------------------------------------------------
    |
    | This URL is used by the console to properly generate URLs when using
    | the Artisan command line tool. You should set this to the root of
    | the application so that it's available within Artisan commands.
    |
    */

    'url' => env('APP_URL', 'http://localhost'),

    /*
    |--------------------------------------------------------------------------
    | Application Timezone
    |--------------------------------------------------------------------------
    |
    | Here you may specify the default timezone for your application, which
    | will be used by the PHP date and date-time functions. The timezone
    | is set to "UTC" by default as it is suitable for most use cases.
    |
    */

    'timezone' => 'UTC',

    /*
    |--------------------------------------------------------------------------
    | Application Locale Configuration
    |--------------------------------------------------------------------------
    |
    | The application locale determines the default locale that will be used
    | by Laravel's translation / localization methods. This option can be
    | set to any locale for which you plan to have translation strings.
    |
    */

    'locale' => env('APP_LOCALE', 'en'),

    'fallback_locale' => env('APP_FALLBACK_LOCALE', 'en'),

    'faker_locale' => env('APP_FAKER_LOCALE', 'en_US'),

    /*
    |--------------------------------------------------------------------------
    | Encryption Key
    |--------------------------------------------------------------------------
    |
    | This key is utilized by Laravel's encryption services and should be set
    | to a random, 32 character string to ensure that all encrypted values
    | are secure. You should do this prior to deploying the application.
    |
    */

    'cipher' => 'AES-256-CBC',

    'key' => env('APP_KEY'),

    'previous_keys' => [
        ...array_filter(
            explode(',', (string) env('APP_PREVIOUS_KEYS', ''))
        ),
    ],

    /*
    |--------------------------------------------------------------------------
    | Maintenance Mode Driver
    |--------------------------------------------------------------------------
    |
    | These configuration options determine the driver used to determine and
    | manage Laravel's "maintenance mode" status. The "cache" driver will
    | allow maintenance mode to be controlled across multiple machines.
    |
    | Supported drivers: "file", "cache"
    |
    */

    /*
    |--------------------------------------------------------------------------
    | Seed User Password
    |--------------------------------------------------------------------------
    |
    | Password given to every account created by the database seeders. The
    | default is for local development only; DatabaseSeeder refuses to run
    | in production while it is still the default.
    |
    */

    'seed_password' => env('SEED_USER_PASSWORD', 'password'),

    /*
    |--------------------------------------------------------------------------
    | Demo Roles
    |--------------------------------------------------------------------------
    |
    | Comma-separated roles that visitors can try without a password through
    | /api/auth/demo-login. Demo sessions are read-only. Leave empty to turn
    | the demo off. super-admin is never offered.
    |
    */

    /*
    | Avatar uploads need a writable disk. Serverless hosts (Vercel) have none,
    | so uploads can be switched off and users fall back to generated avatars.
    */

    'avatar_uploads' => (bool) env('AVATAR_UPLOADS', true),

    // university, school or coaching: the type given to an existing database when it
    // is moved into its first institution, and to institutions made by the demo seeder
    'institution_type' => env('INSTITUTION_TYPE', 'university'),

    // The product's own name, shown where no institution is chosen yet
    'platform_name' => env('PLATFORM_NAME', 'Shikkhaloy'),

    // Days an institution can still sign in after its paid date (with auto-suspend on)
    'subscription_grace_days' => (int) env('SUBSCRIPTION_GRACE_DAYS', 7),

    // Personal emails written from inside the system (CommunicationController)
    'mail_daily_limit_per_user' => (int) env('MAIL_DAILY_LIMIT_PER_USER', 20),
    // Comma-separated recipient domains; empty allows any domain
    'mail_allowed_domains' => array_values(array_filter(array_map(
        fn ($d) => strtolower(trim($d)),
        explode(',', (string) env('MAIL_ALLOWED_DOMAINS', ''))
    ))),

    // Where the Nuxt app lives; password reset emails link back to it
    'frontend_url' => rtrim(env('FRONTEND_URL', 'http://localhost:3000'), '/'),

    'demo_roles' => array_values(array_diff(
        array_filter(array_map('trim', explode(',', (string) env('DEMO_ROLES', '')))),
        ['super-admin'],
    )),

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

];
