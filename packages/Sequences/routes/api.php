<?php

declare(strict_types=1);

use App\Http\Middleware\EnsureHostedWorkspaceAccess;
use App\Http\Middleware\EnsureTokenHasAbility;
use App\Http\Middleware\ForceJsonResponse;
use App\Http\Middleware\HandleIdempotencyKey;
use App\Http\Middleware\SetApiWorkspaceContext;
use App\Http\Middleware\SetCurrentSource;
use Illuminate\Support\Facades\Route;
use Relaticle\Sequences\Data\SequenceOperation;
use Relaticle\Sequences\Http\Controllers\EnrollmentController;
use Relaticle\Sequences\Http\Controllers\SequenceController;
use Relaticle\Sequences\Http\Middleware\EnsureSequencesAccess;

$domain = config('app.api_domain');
Route::group([
    'domain' => $domain,
    'prefix' => $domain ? 'v1/sequences' : 'api/v1/sequences',
    'as' => 'sequences.',
    'middleware' => ['api', ForceJsonResponse::class, 'auth:sanctum,api', SetApiWorkspaceContext::class, 'throttle:api',
        SetCurrentSource::class.':api', EnsureHostedWorkspaceAccess::class, EnsureSequencesAccess::class],
], static function (): void {
    // A replay answers before the controller runs, so the token is checked first.
    $ability = static function (string $name): array {
        $operation = new SequenceOperation($name);

        return [EnsureTokenHasAbility::class.':'.implode(',', $operation->abilities()), ...($operation->isWrite() ? [HandleIdempotencyKey::class] : [])];
    };
    Route::get('/', [SequenceController::class, 'index'])->middleware($ability(SequenceOperation::LIST))->name('index');
    Route::post('/', [SequenceController::class, 'store'])->middleware($ability(SequenceOperation::SAVE))->name('store');
    Route::post('publish', [SequenceController::class, 'publish'])->middleware($ability(SequenceOperation::PUBLISH))->name('publish');
    Route::post('manage', [SequenceController::class, 'manage'])->middleware($ability(SequenceOperation::MANAGE))->name('manage');
    Route::post('preview', [EnrollmentController::class, 'preview'])->middleware($ability(SequenceOperation::PREVIEW))->name('preview');
    Route::post('enroll', [EnrollmentController::class, 'store'])->middleware($ability(SequenceOperation::ENROLL))->name('enroll');
    Route::get('runs', [EnrollmentController::class, 'index'])->middleware($ability(SequenceOperation::RUNS))->name('runs');
    Route::patch('runs', [EnrollmentController::class, 'update'])->middleware($ability(SequenceOperation::COMMAND))->name('update');
    Route::get('{id}/report', [SequenceController::class, 'report'])->middleware($ability(SequenceOperation::REPORT))->whereUlid('id')->name('report');
    Route::get('{id}', [SequenceController::class, 'show'])->middleware($ability(SequenceOperation::GET))->whereUlid('id')->name('show');
});
