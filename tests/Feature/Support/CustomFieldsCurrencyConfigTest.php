<?php

declare(strict_types=1);

it('defaults the custom fields currency to USD with the ICU currency list', function (): void {
    putenv('CUSTOM_FIELDS_DEFAULT_CURRENCY');

    $currency = (require config_path('custom-fields.php'))['currency'];

    expect($currency)->toBe(['default_code' => 'USD', 'currencies' => null]);
});

it('reads the default currency code from CUSTOM_FIELDS_DEFAULT_CURRENCY', function (): void {
    putenv('CUSTOM_FIELDS_DEFAULT_CURRENCY=EUR');

    try {
        $currency = (require config_path('custom-fields.php'))['currency'];

        expect($currency['default_code'])->toBe('EUR');
    } finally {
        putenv('CUSTOM_FIELDS_DEFAULT_CURRENCY');
    }
});
