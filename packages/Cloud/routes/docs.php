<?php

declare(strict_types=1);

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;
use Relaticle\Cloud\Docs\Http\Controllers\DocumentationController;
use Relaticle\Cloud\Docs\Http\Controllers\HelpController;
use Relaticle\Cloud\Docs\Http\Middleware\RecordDocsAgentHit;
use Relaticle\Cloud\Marketing\Http\Middleware\AddVaryAcceptHeader;
use Relaticle\Documentation\Support\DocUrl;

Route::middleware([AddVaryAcceptHeader::class, RecordDocsAgentHit::class])->prefix('developers')->name('documentation.')->group(function (): void {
    Route::get('/', [DocumentationController::class, 'index'])->name('index');
    Route::get('/{moved}', [DocumentationController::class, 'moved'])->name('moved')->whereIn('moved', array_keys(DocumentationController::MOVED));
    Route::get('/{category}', [DocumentationController::class, 'show'])->name('show')->where('category', '[a-z0-9-]+');
    Route::get('/{category}/{slug}', [DocumentationController::class, 'page'])->name('page')->where(['category' => '[a-z0-9-]+', 'slug' => '(?!'.DocUrl::OVERVIEW.'$)[a-z0-9-]+']);
});

Route::middleware([AddVaryAcceptHeader::class, RecordDocsAgentHit::class])->prefix('help')->name('help.')->group(function (): void {
    $renamed = function (Request $request): RedirectResponse {
        $query = $request->getQueryString();

        return redirect(str_replace('custom-fields', 'custom-attributes', $request->getPathInfo()).($query === null ? '' : '?'.$query), 301);
    };
    Route::get('/custom-fields/{slug?}', $renamed)->where('slug', '[a-z0-9-]+');
    Route::get('/getting-started/use-custom-fields', $renamed);

    Route::get('/', [HelpController::class, 'index'])->name('index');
    Route::get('/{category}', [HelpController::class, 'category'])->name('category')->where('category', '[a-z0-9-]+');
    Route::get('/{category}/{slug}', [HelpController::class, 'show'])->name('show')->where(['category' => '[a-z0-9-]+', 'slug' => '[a-z0-9-]+']);
});
