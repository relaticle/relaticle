<?php

declare(strict_types=1);

it('defaults the custom attributes currency to USD with the ICU currency list', function (): void {
    putenv('CUSTOM_ATTRIBUTES_DEFAULT_CURRENCY');

    $currency = (require config_path('custom-attributes.php'))['currency'];

    expect($currency)->toBe(['default_code' => 'USD', 'currencies' => null]);
});

it('reads the default currency code from CUSTOM_ATTRIBUTES_DEFAULT_CURRENCY', function (): void {
    putenv('CUSTOM_ATTRIBUTES_DEFAULT_CURRENCY=EUR');

    try {
        $currency = (require config_path('custom-attributes.php'))['currency'];

        expect($currency['default_code'])->toBe('EUR');
    } finally {
        putenv('CUSTOM_ATTRIBUTES_DEFAULT_CURRENCY');
    }
});
