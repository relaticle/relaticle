<?php

declare(strict_types=1);

use App\Console\Commands\PruneGuestSessionsCommand;
use App\Models\User;
use Illuminate\Support\Facades\DB;

mutates(PruneGuestSessionsCommand::class);

$insertSession = static function (string $id, ?string $userId, int $lastActivity): void {
    DB::table((string) config('session.table', 'sessions'))->insert([
        'id' => $id,
        'user_id' => $userId,
        'ip_address' => '127.0.0.1',
        'user_agent' => 'Pest',
        'payload' => base64_encode('a:0:{}'),
        'last_activity' => $lastActivity,
    ]);
};

it('deletes unauthenticated sessions strictly older than 24 hours and keeps the boundary', function () use ($insertSession): void {
    $this->travelTo('2026-12-19 12:00:00');
    config()->set('session.driver', 'database');

    $cutoff = now()->subHours(24)->getTimestamp();
    $insertSession('stale-guest', null, $cutoff - 1);
    $insertSession('boundary-guest', null, $cutoff);

    $this->artisan('sessions:prune-guests')
        ->expectsOutputToContain('Pruned 1 guest session(s).')
        ->assertSuccessful();

    $table = (string) config('session.table', 'sessions');
    expect(DB::table($table)->where('id', 'stale-guest')->exists())->toBeFalse()
        ->and(DB::table($table)->where('id', 'boundary-guest')->exists())->toBeTrue();
});

it('keeps authenticated sessions regardless of age', function () use ($insertSession): void {
    $this->travelTo('2026-12-19 12:00:00');
    config()->set('session.driver', 'database');

    $user = User::factory()->create();
    $insertSession('old-authed', (string) $user->getKey(), now()->subDays(30)->getTimestamp());

    $this->artisan('sessions:prune-guests')
        ->expectsOutputToContain('Pruned 0 guest session(s).')
        ->assertSuccessful();

    expect(DB::table((string) config('session.table', 'sessions'))->where('id', 'old-authed')->exists())->toBeTrue();
});

it('takes the cutoff from the hours option', function () use ($insertSession): void {
    $this->travelTo('2026-12-19 12:00:00');
    config()->set('session.driver', 'database');

    $insertSession('three-hour-guest', null, now()->subHours(3)->getTimestamp());
    $insertSession('one-hour-guest', null, now()->subHour()->getTimestamp());

    $this->artisan('sessions:prune-guests', ['--hours' => 2])
        ->expectsOutputToContain('Pruned 1 guest session(s).')
        ->assertSuccessful();

    $table = (string) config('session.table', 'sessions');
    expect(DB::table($table)->where('id', 'three-hour-guest')->exists())->toBeFalse()
        ->and(DB::table($table)->where('id', 'one-hour-guest')->exists())->toBeTrue();
});

it('skips pruning when the session driver is not database', function () use ($insertSession): void {
    $this->travelTo('2026-12-19 12:00:00');
    config()->set('session.driver', 'redis');

    $insertSession('stale-guest', null, now()->subDays(2)->getTimestamp());

    $this->artisan('sessions:prune-guests')
        ->expectsOutputToContain('Skipped: session driver is not database.')
        ->assertSuccessful();

    expect(DB::table((string) config('session.table', 'sessions'))->where('id', 'stale-guest')->exists())->toBeTrue();
});

it('is scheduled daily on one server', function (): void {
    $this->artisan('schedule:list')
        ->expectsOutputToContain('sessions:prune-guests')
        ->assertSuccessful();
});
