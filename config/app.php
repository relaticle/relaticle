<?php

declare(strict_types=1);

$commaSeparated = static fn (string $key): array => array_values(array_filter(
    array_map(trim(...), explode(',', (string) env($key, ''))),
));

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

    'version' => env('APP_VERSION', ''),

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

    'trusted_hosts' => $commaSeparated('TRUSTED_HOSTS'),

    'trusted_proxies' => $commaSeparated('TRUSTED_PROXIES'),

    'hsts' => [
        'max_age' => (int) env('HSTS_MAX_AGE', 15552000),
        'include_subdomains' => (bool) env('HSTS_INCLUDE_SUBDOMAINS', false),
    ],

    'csp' => [
        'mode' => env('CSP_MODE', 'enforce'),
        'extra' => [
            'script-src' => $commaSeparated('CSP_SCRIPT_SRC'),
            'style-src' => $commaSeparated('CSP_STYLE_SRC'),
            'img-src' => $commaSeparated('CSP_IMG_SRC'),
            'font-src' => $commaSeparated('CSP_FONT_SRC'),
            'connect-src' => $commaSeparated('CSP_CONNECT_SRC'),
            'frame-src' => $commaSeparated('CSP_FRAME_SRC'),
        ],
    ],

    /*
    |--------------------------------------------------------------------------
    | System Administrator Panel Configuration
    |--------------------------------------------------------------------------
    |
    | These values configure how the system administrator panel is accessed.
    | You can either use a subdomain (sysadmin_domain) or a path (sysadmin_path).
    | If sysadmin_domain is set, it will be used; otherwise, sysadmin_path will be used.
    |
    */

    'sysadmin_domain' => env('SYSADMIN_DOMAIN'),
    'sysadmin_path' => env('SYSADMIN_PATH', 'sysadmin'),

    /*
    |--------------------------------------------------------------------------
    | Application Panel Configuration
    |--------------------------------------------------------------------------
    |
    | These values configure how the main application (CRM) panel is accessed.
    | By default, the panel uses path-based routing at /app. For subdomain
    | routing, set APP_PANEL_DOMAIN (e.g., app.example.com).
    |
    */

    'app_panel_domain' => env('APP_PANEL_DOMAIN'),
    'app_panel_path' => env('APP_PANEL_PATH', 'app'),

    /*
    |--------------------------------------------------------------------------
    | Email Verification Requirement
    |--------------------------------------------------------------------------
    |
    | When true, users must verify their email before using the panels. Set to
    | false for self-hosted deployments without SMTP configured, so the admin
    | created via `php artisan make:filament-user` (or any other registrant)
    | can sign in immediately. Cloud / production deployments should keep the
    | default of true.
    |
    */

    'require_email_verification' => filter_var(env('REQUIRE_EMAIL_VERIFICATION', true), FILTER_VALIDATE_BOOL),

    /*
    |--------------------------------------------------------------------------
    | MCP Server Configuration
    |--------------------------------------------------------------------------
    |
    | The domain where the MCP server is publicly accessible.
    | If set, URL helpers will generate URLs using this domain.
    | Otherwise, the MCP endpoint is available at {APP_URL}/mcp.
    |
    */

    'mcp_domain' => env('MCP_DOMAIN'),
    'mcp_allowed_origins' => array_values(array_filter(
        array_map(trim(...), explode(',', (string) env('MCP_ALLOWED_ORIGINS', ''))),
        static fn (string $origin): bool => $origin !== '',
    )),

    /*
    |--------------------------------------------------------------------------
    | API Configuration
    |--------------------------------------------------------------------------
    |
    | The domain where the REST API is publicly accessible.
    | If set, URL helpers will generate URLs using this domain.
    | Otherwise, the API is available at {APP_URL}/api.
    |
    */

    'api_domain' => env('API_DOMAIN'),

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

    'timezone' => env('APP_TIMEZONE', 'UTC'),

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

    'default_locale' => env('APP_LOCALE', 'en'),

    'available_locales' => ['en', 'de', 'es', 'fr', 'it', 'sv'],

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

    'maintenance' => [
        'driver' => env('APP_MAINTENANCE_DRIVER', 'file'),
        'store' => env('APP_MAINTENANCE_STORE', 'database'),
    ],

    /*
    |--------------------------------------------------------------------------
    | Health Checks
    |--------------------------------------------------------------------------
    |
    | When enabled, Spatie Health will register all application health checks.
    | Set the HEALTH_CHECKS_ENABLED environment variable to true to activate.
    |
    */

    'health_checks_enabled' => (bool) env('HEALTH_CHECKS_ENABLED', false),

];
