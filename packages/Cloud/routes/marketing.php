<?php

declare(strict_types=1);

use App\Features\EmailIntegration;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Route;
use Laravel\Pennant\Feature;
use Relaticle\Cloud\Marketing\Enums\ConnectableAssistant;
use Relaticle\Cloud\Marketing\Http\Controllers\AlternativesController;
use Relaticle\Cloud\Marketing\Http\Controllers\AssistantPagesController;
use Relaticle\Cloud\Marketing\Http\Controllers\ComparisonController;
use Relaticle\Cloud\Marketing\Http\Controllers\ContactController;
use Relaticle\Cloud\Marketing\Http\Controllers\HomeController;
use Relaticle\Cloud\Marketing\Http\Controllers\PrivacyPolicyController;
use Relaticle\Cloud\Marketing\Http\Controllers\TermsOfServiceController;
use Relaticle\Cloud\Marketing\Http\Middleware\AddVaryAcceptHeader;
use Relaticle\Cloud\Marketing\Http\Middleware\CanonicalizeMarkdownResponse;
use Spatie\Honeypot\ProtectAgainstSpam;
use Spatie\MarkdownResponse\Middleware\ProvideMarkdownResponse;

Route::middleware([CanonicalizeMarkdownResponse::class, ProvideMarkdownResponse::class, AddVaryAcceptHeader::class])->group(function (): void {
    Route::get('/', HomeController::class)->name('home');
    Route::get('/terms-of-service', TermsOfServiceController::class)->name('terms.show');
    Route::get('/privacy-policy', PrivacyPolicyController::class)->name('policy.show');
    Route::get('/pricing', fn (): View => view('cloud::marketing.pricing'))->name('pricing');
    Route::get('/press', fn (): View => view('cloud::marketing.press'))->name('press');
    Route::get('/about', fn (): View => view('cloud::marketing.about'))->name('about');
    Route::get('/ai', fn (): View => view('cloud::marketing.ai'))->name('ai');
    Route::get('/ai-native-crm', fn (): View => view('cloud::marketing.ai-native-crm'))->name('aiNativeCrm');
    Route::get('/self-hosted', fn (): View => view('cloud::marketing.self-hosted'))->name('selfHosted');

    foreach (ConnectableAssistant::cases() as $assistant) {
        Route::get("/crm-for-{$assistant->value}", [AssistantPagesController::class, 'show'])
            ->defaults('assistant', $assistant->value)
            ->name($assistant->routeName());
    }

    Route::get('/security', fn (): View => view('cloud::marketing.security'))->name('security');
    Route::get('/crm-for-cleaning-business', fn (): View => view('cloud::marketing.crm-for-cleaning-business'))->name('crmForCleaningBusiness');

    Route::get('/email-and-calendar', function (): View {
        abort_unless(Feature::active(EmailIntegration::class), 404);

        return view('cloud::marketing.email-and-calendar');
    })->name('emailAndCalendar');

    Route::get('/compare/relaticle-vs-{competitor}', [ComparisonController::class, 'show'])->name('compare.show');
    Route::get('/alternatives/{competitor}', [AlternativesController::class, 'show'])->name('alternatives.show');
    Route::get('/contact', [ContactController::class, 'show'])->name('contact');
});

Route::post('/contact', [ContactController::class, 'store'])->middleware(['throttle:5,1,contact-form', ProtectAgainstSpam::class])->name('contact.store');
