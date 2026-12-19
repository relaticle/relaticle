<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Providers;

use Illuminate\Support\Facades\Lang;
use Illuminate\Support\ServiceProvider;
use Relaticle\CustomAttributes\Services\ValidationService;

final class ValidationServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->singleton(ValidationService::class, fn (mixed $app): ValidationService => new ValidationService);
    }

    public function boot(): void
    {
        $this->registerPhoneValidationMessage();
    }

    private function registerPhoneValidationMessage(): void
    {
        // Add phone validation message if not already defined
        $this->app->booted(function (): void {
            if (! Lang::has('validation.phone')) {
                Lang::addLines([
                    'validation.phone' => __('custom-attributes::custom-attributes.validation.messages.phone'),
                ], Lang::getLocale());
            }
        });
    }
}
