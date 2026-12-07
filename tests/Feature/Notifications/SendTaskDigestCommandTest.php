<?php

declare(strict_types=1);

use App\Console\Commands\SendTaskDigestCommand;
use App\Enums\CreationSource;
use App\Enums\Plan;
use App\Features\OnboardSeed;
use App\Mail\TaskDigestMail;
use App\Models\Task;
use App\Models\User;
use App\Services\Notifications\DigestService;
use Illuminate\Routing\Exceptions\UrlGenerationException;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Laravel\Pennant\Feature;

mutates(SendTaskDigestCommand::class, DigestService::class);

beforeEach(function (): void {
    Feature::define(OnboardSeed::class, false);
    Mail::fake();
});

function digestCmdSetDue(Task $task, string $workspaceId, DateTimeInterface $dueAt): void
{
    $field = DB::table('custom_attributes')->where('tenant_id', $workspaceId)
        ->where('entity_type', 'task')->where('code', 'due_date')->first();
    DB::table('custom_attribute_values')->insert([
        'id' => (string) Str::ulid(),
        'entity_type' => 'task',
        'entity_id' => $task->id,
        'custom_attribute_id' => trim((string) $field->id),
        'tenant_id' => $workspaceId,
        'datetime_value' => $dueAt->format('Y-m-d H:i:s'),
    ]);
}

function userWithDueTask(string $timezone, bool $digestEmail = true): User
{
    $user = User::factory()->withPersonalWorkspace()->create(['timezone' => $timezone, 'last_login_at' => now()]);

    if (! $digestEmail) {
        $user->update(['notification_preferences' => ['task_digest' => ['email' => false]]]);
    }

    $task = Task::factory()->for($user->currentWorkspace)->create(['title' => 'Due task']);
    $task->assignees()->attach($user);
    digestCmdSetDue($task, $user->currentWorkspace->id, now()->subDay());

    return $user;
}

it('queues a digest for a user at 08:00 local time', function (): void {
    $this->travelTo(Date::parse('2026-06-29 08:00:00', 'UTC'));
    $user = userWithDueTask('UTC');

    $this->artisan('notifications:send-task-digest')->assertSuccessful();

    Mail::assertQueued(TaskDigestMail::class, fn (TaskDigestMail $mail): bool => $mail->hasTo($user->email));
});

it('queues one digest per workspace that has due tasks', function (): void {
    $this->travelTo(Date::parse('2026-06-29 08:00:00', 'UTC'));
    $user = userWithDueTask('UTC');
    $personal = $user->currentWorkspace;

    $shared = User::factory()->withPersonalWorkspace()->create()->currentWorkspace;
    $shared->users()->attach($user, ['role' => 'member']);
    $task = Task::factory()->for($shared)->create(['title' => 'Shared task']);
    $task->assignees()->attach($user);
    digestCmdSetDue($task, $shared->id, now());

    $idle = User::factory()->withPersonalWorkspace()->create()->currentWorkspace;
    $idle->users()->attach($user, ['role' => 'member']);

    $this->artisan('notifications:send-task-digest')->expectsOutput('Queued 2 task digest email(s).')->assertSuccessful();

    Mail::assertQueuedCount(2);
    Mail::assertQueued(TaskDigestMail::class, fn (TaskDigestMail $mail): bool => $mail->workspace->is($personal) && $mail->digest->overdueCount() === 1);
    Mail::assertQueued(TaskDigestMail::class, fn (TaskDigestMail $mail): bool => $mail->workspace->is($shared) && $mail->digest->upcomingCount() === 1);
});

it('keeps sending the other workspaces when one workspace digest fails', function (): void {
    Exceptions::fake();
    $this->travelTo(Date::parse('2026-06-29 08:00:00', 'UTC'));
    $user = userWithDueTask('UTC');

    $broken = User::factory()->withPersonalWorkspace()->create()->currentWorkspace;
    $broken->users()->attach($user, ['role' => 'member']);
    $task = Task::factory()->for($broken)->create();
    $task->assignees()->attach($user);
    digestCmdSetDue($task, $broken->id, now());
    DB::table('workspaces')->where('id', $broken->id)->update(['slug' => '']);

    $this->artisan('notifications:send-task-digest')->expectsOutput('Queued 1 task digest email(s).')->assertSuccessful();

    Mail::assertQueued(TaskDigestMail::class, fn (TaskDigestMail $mail): bool => $mail->workspace->is($user->currentWorkspace));
    Exceptions::assertReported(UrlGenerationException::class);
});

it('sends each workspace digest once a day when the command runs twice', function (): void {
    $this->travelTo(Date::parse('2026-06-29 08:00:00', 'UTC'));
    userWithDueTask('UTC');

    $this->artisan('notifications:send-task-digest')->expectsOutput('Queued 1 task digest email(s).');
    $this->travelTo(Date::parse('2026-06-29 08:40:00', 'UTC'));
    $this->artisan('notifications:send-task-digest')->expectsOutput('Queued 0 task digest email(s).');

    Mail::assertQueuedCount(1);
});

it('does not queue outside 08:00 local time', function (): void {
    $this->travelTo(Date::parse('2026-06-29 09:00:00', 'UTC'));
    userWithDueTask('UTC');

    $this->artisan('notifications:send-task-digest')->assertSuccessful();

    Mail::assertNothingQueued();
});

it('filters recipients by timezone so only users at their local 08:00 are queued', function (): void {
    // At 23:00 UTC, Asia/Tokyo (UTC+9) is 08:00 the next day, while UTC is 23:00.
    $this->travelTo(Date::parse('2026-06-29 23:00:00', 'UTC'));
    $tokyo = userWithDueTask('Asia/Tokyo');
    $utc = userWithDueTask('UTC');

    $this->artisan('notifications:send-task-digest')->assertSuccessful();

    Mail::assertQueued(TaskDigestMail::class, fn (TaskDigestMail $mail): bool => $mail->hasTo($tokyo->email));
    Mail::assertNotQueued(TaskDigestMail::class, fn (TaskDigestMail $mail): bool => $mail->hasTo($utc->email));
});

it('leaves tasks in a paused workspace out of the digest', function (): void {
    withHostedBilling();
    $this->travelTo(Date::parse('2026-06-29 08:00:00', 'UTC'));
    $paused = userWithDueTask('UTC');
    $trialing = userWithDueTask('UTC');
    $trialing->currentWorkspace->forceFill(['plan' => Plan::Pro, 'trial_ends_at' => now()->addDays(5)])->save();

    $this->artisan('notifications:send-task-digest')->assertSuccessful();

    Mail::assertQueued(TaskDigestMail::class, fn (TaskDigestMail $mail): bool => $mail->hasTo($trialing->email));
    Mail::assertNotQueued(TaskDigestMail::class, fn (TaskDigestMail $mail): bool => $mail->hasTo($paused->email));
});

it('suppresses the digest when the user has no due tasks', function (): void {
    $this->travelTo(Date::parse('2026-06-29 08:00:00', 'UTC'));
    User::factory()->withPersonalWorkspace()->create(['timezone' => 'UTC']);

    $this->artisan('notifications:send-task-digest')->assertSuccessful();

    Mail::assertNothingQueued();
});

it('does not queue when the digest email channel is off', function (): void {
    $this->travelTo(Date::parse('2026-06-29 08:00:00', 'UTC'));
    userWithDueTask('UTC', digestEmail: false);

    $this->artisan('notifications:send-task-digest')->assertSuccessful();

    Mail::assertNothingQueued();
});

it('skips users who have not logged in for 30 days', function (): void {
    $this->travelTo(Date::parse('2026-06-29 08:00:00', 'UTC'));
    $user = userWithDueTask('UTC');
    $user->forceFill(['last_login_at' => now()->subDays(31)])->saveQuietly();

    $this->artisan('notifications:send-task-digest')->assertSuccessful();

    Mail::assertNothingQueued();
});

it('skips users who never logged in', function (): void {
    $this->travelTo(Date::parse('2026-06-29 08:00:00', 'UTC'));
    $user = userWithDueTask('UTC');
    $user->forceFill(['last_login_at' => null])->saveQuietly();

    $this->artisan('notifications:send-task-digest')->assertSuccessful();

    Mail::assertNothingQueued();
});

it('leaves seeded demo tasks out of the digest', function (): void {
    $this->travelTo(Date::parse('2026-06-29 08:00:00', 'UTC'));
    $user = User::factory()->withPersonalWorkspace()->create(['timezone' => 'UTC', 'last_login_at' => now()]);
    $task = Task::factory()->for($user->currentWorkspace)->create(['title' => 'Demo task', 'creation_source' => CreationSource::SAMPLE]);
    $task->assignees()->attach($user);
    digestCmdSetDue($task, $user->currentWorkspace->id, now()->subDay());

    $this->artisan('notifications:send-task-digest')->assertSuccessful();

    Mail::assertNothingQueued();
});
