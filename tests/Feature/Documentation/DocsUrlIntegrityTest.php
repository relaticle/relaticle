<?php

declare(strict_types=1);

use Relaticle\Documentation\Support\DocUrl;

mutates(DocUrl::class);

it('keeps the committed api reference identical to the page scribe generates', function (): void {
    $regenerated = view('scribe::external.scalar', [
        'metadata' => ['openapi_spec_url' => route('scribe.openapi'), 'title' => config('scribe.title')],
        'htmlAttributes' => [],
    ])->render();

    expect(view('scribe.index')->render())->toBe($regenerated);
});

it('prefixes a localized help url by its registered route, whatever the install language is', function (): void {
    config()->set('app.default_locale', 'de');
    app()->setLocale('de');

    expect(DocUrl::area('help'))->toEndWith('/de/help');
})->skip(fn (): bool => ! class_exists('Relaticle\Cloud\CloudServiceProvider'), 'Localized help routes come from the cloud package.');
