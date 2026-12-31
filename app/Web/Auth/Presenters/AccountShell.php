<?php

declare(strict_types=1);

namespace App\Web\Auth\Presenters;

/**
 * The logo above and the small print below every page a visitor signs in with.
 */
final readonly class AccountShell
{
    /**
     * @return array<string, mixed>
     */
    public function props(): array
    {
        $terms = config('relaticle.legal.terms_url');

        return [
            'home' => url('/'),
            'name' => config('app.name'),
            'terms' => $terms ? ['url' => $terms, 'text' => __('auth.footer.terms_notice'), 'label' => __('auth.footer.terms_of_service')] : null,
            'copyright' => __('auth.footer.copyright', ['year' => now()->year]),
            'links' => $this->links(['privacy_policy' => 'privacy_url', 'support' => 'contact_url']),
        ];
    }

    /**
     * @return list<array{label: string, url: string}>
     */
    public function legalLinks(): array
    {
        return $this->links(['privacy_policy' => 'privacy_url', 'terms_of_service' => 'terms_url']);
    }

    /**
     * @return array<string, string>
     */
    public function strings(): array
    {
        return [
            'close' => __('Close'),
            'show_password' => __('filament-forms::components.text_input.actions.show_password.label'),
            'hide_password' => __('filament-forms::components.text_input.actions.hide_password.label'),
        ];
    }

    /**
     * @param  array<string, string>  $pages  the text in `auth.footer` and the setting that holds the address
     * @return list<array{label: string, url: string}>
     */
    private function links(array $pages): array
    {
        return array_values(collect($pages)
            ->map(static fn (string $setting, string $text): array => ['label' => __("auth.footer.{$text}"), 'url' => (string) config("relaticle.legal.{$setting}")])
            ->filter(static fn (array $link): bool => $link['url'] !== '')
            ->all());
    }
}
