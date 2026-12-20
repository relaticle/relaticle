<?php

declare(strict_types=1);

use App\Features\Billing;
use App\Models\User;
use App\Services\SelfHostedEntitlements;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Laravel\Ai\Responses\Data\TextUsage;
use Laravel\Pennant\Feature;
use Relaticle\Chat\Commands\ReleaseOrphanedReservationsCommand;
use Relaticle\Chat\Enums\AiCreditType;
use Relaticle\Chat\Models\AiCreditBalance;
use Relaticle\Chat\Models\AiCreditTransaction;
use Relaticle\Chat\Queries\ChatSpendQuery;
use Relaticle\Chat\Services\CreditService;
use Relaticle\Cloud\Entitlements\PlanEntitlements;

mutates(CreditService::class, ReleaseOrphanedReservationsCommand::class, SelfHostedEntitlements::class, PlanEntitlements::class);

it('reserves exactly once for the same reservation key', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $service = app(CreditService::class);
    $service->resetPeriod($workspace);

    $before = $service->getBalance($workspace);

    expect($service->reserveCredit($workspace, reservationKey: 'reserve-turn-1'))->toBeTrue();
    expect($service->reserveCredit($workspace, reservationKey: 'reserve-turn-1'))->toBeTrue();

    expect($service->getBalance($workspace))->toBe($before - 1);
    expect(AiCreditTransaction::query()
        ->where('workspace_id', $workspace->getKey())
        ->where('type', AiCreditType::Reservation->value)
        ->count())->toBe(1);
});

it('writes a reservation ledger row with the key and conversation', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $service = app(CreditService::class);
    $service->resetPeriod($workspace);

    DB::table('agent_conversations')->insert([
        'id' => 'conv-x',
        'participant_type' => 'user',
        'participant_id' => (string) $user->getKey(),
        'workspace_id' => $workspace->getKey(),
        'title' => 'reservation ledger',
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $service->reserveCredit($workspace, reservationKey: 'reserve-turn-2', conversationId: 'conv-x', userId: (string) $user->getKey());

    $row = AiCreditTransaction::query()
        ->where('workspace_id', $workspace->getKey())
        ->where('idempotency_key', 'reserve-turn-2')
        ->first();

    expect($row)->not->toBeNull()
        ->and($row->type)->toBe(AiCreditType::Reservation)
        ->and($row->conversation_id)->toBe('conv-x')
        ->and((int) $row->credits_charged)->toBe(1);
});

it('refunds orphaned reservations older than the age window', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $service = app(CreditService::class);
    $service->resetPeriod($workspace);

    $service->reserveCredit($workspace, reservationKey: 'reserve-orphan-1', conversationId: null, userId: (string) $user->getKey());
    $afterReserve = $service->getBalance($workspace);

    AiCreditTransaction::query()
        ->where('idempotency_key', 'reserve-orphan-1')
        ->update(['created_at' => now()->subHour()]);

    Artisan::call('chat:release-orphaned-reservations', ['--age' => 30]);

    expect($service->getBalance($workspace))->toBe($afterReserve + 1);
    expect(AiCreditTransaction::query()
        ->where('workspace_id', $workspace->getKey())
        ->where('idempotency_key', 'resolve-orphan-1')
        ->where('type', AiCreditType::Refund->value)
        ->where('metadata->cause', 'orphaned')
        ->exists())->toBeTrue();
});

it('refunds the whole of an orphaned reservation that held several credits', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $service = app(CreditService::class);
    $service->resetPeriod($workspace);
    $before = $service->getBalance($workspace);

    expect($service->reserveCredit($workspace, reservationKey: 'reserve-turn-several', userId: (string) $user->getKey(), credits: 10))->toBeTrue()
        ->and($service->getBalance($workspace))->toBe($before - 10);

    AiCreditTransaction::query()->where('idempotency_key', 'reserve-turn-several')->update(['created_at' => now()->subHour()]);
    Artisan::call('chat:release-orphaned-reservations', ['--age' => 30]);

    expect($service->getBalance($workspace))->toBe($before)
        ->and(AiCreditTransaction::query()->where('idempotency_key', 'resolve-turn-several')->value('credits_charged'))->toBe(10);
});

it('leaves an autofill hold waiting in the queue to autofill', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $service = app(CreditService::class);
    $service->resetPeriod($workspace);
    $before = $service->getBalance($workspace);

    $service->reserveCredit($workspace, reservationKey: 'reserve-autofill-01row-1', userId: (string) $user->getKey(), credits: 10);
    AiCreditTransaction::query()->where('idempotency_key', 'reserve-autofill-01row-1')->update(['created_at' => now()->subHours(3)]);
    Artisan::call('chat:release-orphaned-reservations', ['--age' => 30]);

    expect($service->getBalance($workspace))->toBe($before - 10)
        ->and(AiCreditTransaction::query()->where('idempotency_key', 'resolve-autofill-01row-1')->exists())->toBeFalse()
        ->and(Artisan::output())->toContain('Refunded 0 orphaned reservations.');
});

it('refunds an autofill hold older than 24 hours when its enrichment row is no longer active', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $service = app(CreditService::class);
    $service->resetPeriod($workspace);
    $before = $service->getBalance($workspace);

    $failedId = (string) Str::ulid();
    DB::table('enrichments')->insert([
        'id' => $failedId,
        'workspace_id' => $workspace->getKey(),
        'record_type' => 'company',
        'record_id' => (string) Str::ulid(),
        'kind' => 'attributes_autofill',
        'status' => 'failed',
        'source' => 'web',
        'attempt' => 1,
        'created_at' => now()->subHours(25),
        'updated_at' => now()->subHours(25),
    ]);

    $service->reserveCredit($workspace, reservationKey: "reserve-autofill-{$failedId}-1", userId: (string) $user->getKey(), credits: 6);
    $service->reserveCredit($workspace, reservationKey: 'reserve-autofill-missing-1', userId: (string) $user->getKey(), credits: 4);
    AiCreditTransaction::query()
        ->whereIn('idempotency_key', ["reserve-autofill-{$failedId}-1", 'reserve-autofill-missing-1'])
        ->update(['created_at' => now()->subHours(25)]);

    Artisan::call('chat:release-orphaned-reservations', ['--age' => 30]);

    expect($service->getBalance($workspace))->toBe($before)
        ->and(AiCreditTransaction::query()->where('idempotency_key', "resolve-autofill-{$failedId}-1")->where('metadata->cause', 'orphaned')->exists())->toBeTrue()
        ->and(AiCreditTransaction::query()->where('idempotency_key', 'resolve-autofill-missing-1')->where('metadata->cause', 'orphaned')->exists())->toBeTrue()
        ->and(Artisan::output())->toContain('Refunded 2 orphaned reservations.');
});

it('keeps an autofill hold older than 24 hours while its enrichment attempt is still queued or running', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $service = app(CreditService::class);
    $service->resetPeriod($workspace);
    $before = $service->getBalance($workspace);

    $queuedId = (string) Str::ulid();
    $runningId = (string) Str::ulid();
    DB::table('enrichments')->insert([
        [
            'id' => $queuedId,
            'workspace_id' => $workspace->getKey(),
            'record_type' => 'company',
            'record_id' => (string) Str::ulid(),
            'kind' => 'attributes_autofill',
            'status' => 'queued',
            'source' => 'web',
            'attempt' => 1,
            'created_at' => now()->subHours(25),
            'updated_at' => now()->subHours(25),
        ],
        [
            'id' => $runningId,
            'workspace_id' => $workspace->getKey(),
            'record_type' => 'company',
            'record_id' => (string) Str::ulid(),
            'kind' => 'attributes_autofill',
            'status' => 'running',
            'source' => 'web',
            'attempt' => 2,
            'created_at' => now()->subHours(25),
            'updated_at' => now()->subHours(25),
        ],
    ]);

    $service->reserveCredit($workspace, reservationKey: "reserve-autofill-{$queuedId}-1", userId: (string) $user->getKey(), credits: 6);
    $service->reserveCredit($workspace, reservationKey: "reserve-autofill-{$runningId}-2", userId: (string) $user->getKey(), credits: 4);
    AiCreditTransaction::query()
        ->whereIn('idempotency_key', ["reserve-autofill-{$queuedId}-1", "reserve-autofill-{$runningId}-2"])
        ->update(['created_at' => now()->subHours(25)]);

    Artisan::call('chat:release-orphaned-reservations', ['--age' => 30]);

    expect($service->getBalance($workspace))->toBe($before - 10)
        ->and(AiCreditTransaction::query()->whereIn('idempotency_key', ["resolve-autofill-{$queuedId}-1", "resolve-autofill-{$runningId}-2"])->exists())->toBeFalse()
        ->and(Artisan::output())->toContain('Refunded 0 orphaned reservations.');
});

it('neither refunds nor reports an orphaned reservation of an unmetered workspace', function (): void {
    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $service = app(CreditService::class);
    $service->resetPeriod($workspace);

    $service->reserveCredit($workspace, reservationKey: 'reserve-unmetered-1', conversationId: null, userId: (string) $user->getKey());
    $afterReserve = $service->getBalance($workspace);

    AiCreditTransaction::query()
        ->where('idempotency_key', 'reserve-unmetered-1')
        ->update(['created_at' => now()->subHour()]);

    Feature::define(Billing::class, false);
    Feature::flushCache();

    Artisan::call('chat:release-orphaned-reservations', ['--age' => 30]);

    expect(Artisan::output())->not->toContain('Refunding orphaned reservation')
        ->toContain('Refunded 0 orphaned reservations.')
        ->and($service->getBalance($workspace))->toBe($afterReserve)
        ->and(AiCreditTransaction::query()->where('idempotency_key', 'resolve-unmetered-1')->exists())->toBeFalse();
});

it('does not refund reservations that were settled', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $service = app(CreditService::class);
    $service->resetPeriod($workspace);

    $service->reserveCredit($workspace, reservationKey: 'reserve-settled-1', conversationId: null, userId: (string) $user->getKey());
    $service->settleReservation(
        workspace: $workspace,
        user: $user,
        type: AiCreditType::Chat,
        model: 'claude-sonnet-4',
        usage: new TextUsage(10, 10),
        resolutionKey: 'resolve-settled-1',
    );

    AiCreditTransaction::query()
        ->where('idempotency_key', 'reserve-settled-1')
        ->update(['created_at' => now()->subHour()]);

    $balanceBefore = $service->getBalance($workspace);

    Artisan::call('chat:release-orphaned-reservations', ['--age' => 30]);

    expect($service->getBalance($workspace))->toBe($balanceBefore);
    expect(AiCreditTransaction::query()
        ->where('workspace_id', $workspace->getKey())
        ->where('idempotency_key', 'resolve-settled-1')
        ->count())->toBe(1);
});

it('makes a late settle a no-op after the sweeper refunded the turn', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $service = app(CreditService::class);
    $service->resetPeriod($workspace);

    $service->reserveCredit($workspace, reservationKey: 'reserve-race-1', conversationId: null, userId: (string) $user->getKey());

    AiCreditTransaction::query()
        ->where('idempotency_key', 'reserve-race-1')
        ->update(['created_at' => now()->subHour()]);

    Artisan::call('chat:release-orphaned-reservations', ['--age' => 30]);
    $afterRefund = $service->getBalance($workspace);

    $service->settleReservation(
        workspace: $workspace,
        user: $user,
        type: AiCreditType::Chat,
        model: 'claude-sonnet-4',
        usage: new TextUsage(999, 999),
        toolCallsCount: 5,
        resolutionKey: 'resolve-race-1',
    );

    expect($service->getBalance($workspace))->toBe($afterRefund);
    expect(AiCreditTransaction::query()
        ->where('workspace_id', $workspace->getKey())
        ->where('idempotency_key', 'resolve-race-1')
        ->count())->toBe(1);
});

it('still reserves without a key (legacy path) by only decrementing the balance', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $service = app(CreditService::class);
    $service->resetPeriod($workspace);

    $before = $service->getBalance($workspace);

    expect($service->reserveCredit($workspace))->toBeTrue();
    expect($service->getBalance($workspace))->toBe($before - 1);
    expect(AiCreditTransaction::query()
        ->where('workspace_id', $workspace->getKey())
        ->where('type', AiCreditType::Reservation->value)
        ->count())->toBe(0);
});

it('fails the reservation when the workspace has no credits left', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $service = app(CreditService::class);
    $service->resetPeriod($workspace);

    AiCreditBalance::query()->where('workspace_id', $workspace->getKey())->update(['credits_remaining' => 0]);

    expect($service->reserveCredit($workspace, reservationKey: 'reserve-broke-1'))->toBeFalse();
    expect(AiCreditTransaction::query()
        ->where('workspace_id', $workspace->getKey())
        ->where('idempotency_key', 'reserve-broke-1')
        ->exists())->toBeFalse();
});

it('ignores non-positive reservation amounts without altering balance or ledger', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $service = app(CreditService::class);
    $service->resetPeriod($workspace);
    $before = $service->getBalance($workspace);

    expect($service->reserveCredit($workspace, reservationKey: 'reserve-zero-1', credits: 0))->toBeTrue()
        ->and($service->reserveCredit($workspace, reservationKey: 'reserve-neg-1', credits: -5))->toBeTrue()
        ->and($service->getBalance($workspace))->toBe($before)
        ->and(AiCreditTransaction::query()->where('workspace_id', $workspace->getKey())->where('type', AiCreditType::Reservation->value)->count())->toBe(0);
});

it('records token metadata when settling a flat reservation so spend reporting counts it', function (): void {
    withHostedBilling();

    $user = User::factory()->withPersonalWorkspace()->create();
    $workspace = $user->currentWorkspace;
    $service = app(CreditService::class);
    $service->resetPeriod($workspace);

    expect($service->reserveCredit($workspace, reservationKey: 'reserve-autofill-spend', credits: 2))->toBeTrue();

    $service->settleFlatReservation(
        workspace: $workspace,
        user: $user,
        type: AiCreditType::Autofill,
        credits: 2,
        model: 'claude-haiku-4-5',
        inputTokens: 450,
        outputTokens: 80,
        webSearchCount: 1,
        reservationKey: 'reserve-autofill-spend',
        resolutionKey: 'resolve-autofill-spend',
    );

    $spend = app(ChatSpendQuery::class)->forWindow(now()->subMinute(), now()->addMinute());

    expect($spend['rows_without_tokens'])->toBe(0)
        ->and($spend['by_model']['claude-haiku-4-5']['prompt_tokens'] ?? null)->toBe(450)
        ->and($spend['by_model']['claude-haiku-4-5']['output_tokens'] ?? null)->toBe(80);
});
