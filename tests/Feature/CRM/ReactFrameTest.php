<?php

declare(strict_types=1);

use App\Domain\Inbox\Actions\DecideInboxRequest;
use App\Domain\Inbox\Actions\MarkAllNotificationsRead;
use App\Domain\Inbox\Actions\MarkNotificationRead;
use App\Enums\CreationSource;
use App\Enums\WorkspaceRole;
use App\Exceptions\ReactPageException;
use App\Features\EmailIntegration;
use App\Features\OnboardSeed;
use App\Filament\Pages\Dashboard;
use App\Filament\Resources\CompanyResource;
use App\Models\Company;
use App\Models\Favorite;
use App\Models\Notification;
use App\Models\People;
use App\Models\User;
use App\Models\Workspace;
use App\Models\WorkspaceInvitation;
use App\Web\Chats\Presenters\SidebarChats;
use App\Web\Favorites\Controllers\FavoriteController;
use App\Web\Favorites\Controllers\FavoriteFolderController;
use App\Web\Frame\Controllers\PageErrorController;
use App\Web\Frame\Presenters\PageFrame;
use App\Web\Frame\Presenters\SidebarFavorites;
use App\Web\Frame\Presenters\WaitingNotices;
use App\Web\Inbox\Controllers\InboxController;
use App\Web\Inbox\Controllers\InboxNotificationController;
use App\Web\Inbox\Controllers\InboxRequestController;
use App\Web\Inbox\Presenters\InboxPanel;
use App\Web\Onboarding\Controllers\GuideController;
use App\Web\Onboarding\Controllers\SampleDataController;
use App\Web\Onboarding\Presenters\SidebarGuide;
use App\Web\Search\Controllers\SearchController;
use App\Web\Workspaces\Controllers\PendingInvitationController;
use App\Web\Workspaces\Controllers\WorkspaceDeletionController;
use App\Web\Workspaces\Controllers\WorkspaceInvitationController;
use App\Web\Workspaces\Presenters\InvitationCard;
use Filament\Facades\Filament;
use Filament\Notifications\Notification as FilamentNotification;
use Filament\Notifications\NotificationMailbox;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia;
use Laravel\Pennant\Feature;

mutates(GuideController::class, InvitationCard::class, PendingInvitationController::class, SampleDataController::class, SidebarGuide::class, WaitingNotices::class, WorkspaceDeletionController::class, WorkspaceInvitationController::class, DecideInboxRequest::class, MarkAllNotificationsRead::class, MarkNotificationRead::class, FavoriteController::class, FavoriteFolderController::class, InboxController::class, InboxNotificationController::class, InboxRequestController::class, PageErrorController::class, SearchController::class, InboxPanel::class, PageFrame::class, SidebarChats::class, SidebarFavorites::class);

beforeEach(function (): void {
    Feature::define(OnboardSeed::class, false);
    Feature::for(null)->activate(EmailIntegration::class);

    $this->user = User::factory()->withWorkspace()->create();
    $this->workspace = $this->user->currentWorkspace;
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey()]);
    $this->actingAs($this->user);
    Filament::setCurrentPanel('app');
    $this->page = CompanyResource::getUrl(tenant: $this->workspace);
    $this->frame = Str::beforeLast($this->page, '/').'/frame';
});

function frameNotification(User $user, ?Workspace $workspace, string $title): Notification
{
    return Notification::factory()->for($user, 'notifiable')->create(['workspace_id' => $workspace?->getKey(), 'data' => ['format' => 'filament', 'title' => $title, 'duration' => 'persistent']]);
}

function frameChats(User $user, Workspace $workspace, int $count): void
{
    foreach (range(1, $count) as $number) {
        DB::table('agent_conversations')->insert([
            'id' => (string) Str::uuid7(),
            'participant_type' => 'user',
            'participant_id' => $user->getKey(),
            'workspace_id' => $workspace->getKey(),
            'title' => "Chat {$number}",
            'created_at' => now()->addMinutes($number),
            'updated_at' => now()->addMinutes($number),
        ]);
    }
}

/**
 * @return list<TestResponse>
 */
function callFrameRoutes(string $frame): array
{
    $id = (string) Str::uuid();

    return array_map(static fn (array $route): TestResponse => test()->call($route[0], "{$frame}/{$route[1]}"), [
        ['POST', 'folders'], ['PUT', 'folders/x'], ['DELETE', 'folders/x'], ['PUT', 'favorites/x'], ['DELETE', 'favorites/x'],
        ['GET', 'search'], ['GET', 'inbox'], ['PUT', 'inbox'], ['PUT', "inbox/{$id}"], ['DELETE', "inbox/{$id}"], ['PUT', 'requests/email_access/x'],
        ['DELETE', 'guide'], ['DELETE', 'sample-data'], ['GET', 'invitations/create'], ['POST', 'invitations'],
        ['PUT', 'pending-invitations/x'], ['DELETE', 'pending-invitations/x'], ['DELETE', 'deletion'],
        ['GET', 'inbox-emails/email/x'], ['POST', 'mailboxes/x/retry'], ['GET', 'emails/x'],
    ]);
}

it('sends the page its menus, favorites and chats', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Acme']);
    $folder = favoriteFolderFor($this->user, $this->workspace, 'Renewals', 1);
    favoriteFor($this->user, $this->workspace, $company, 1, $folder);
    frameChats($this->user, $this->workspace, 8);
    $other = Workspace::factory()->create(['name' => 'Second']);
    $other->users()->attach($this->user, ['role' => WorkspaceRole::Member->value]);

    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('frame.workspace.name', $this->workspace->name)
        ->where('frame.workspaces.0.name', 'Second')
        ->where('frame.user.name', $this->user->name)
        ->where('frame.canInvite', true)
        ->where('frame.navigation', fn ($groups): bool => collect($groups)->flatMap(fn (array $group): array => $group['items'])->where('isActive', true)->pluck('url')->all() === [$this->page])
        ->where('frame.userMenu', fn ($groups): bool => collect($groups)->flatten(1)->where('isPost', true)->pluck('url')->all() === [Filament::getLogoutUrl()])
        ->where('favorites.0.name', 'Renewals')
        ->where('favorites.0.items.0.name', 'Acme')
        ->where('favorites.0.items.0.url', "{$this->page}/{$company->id}")
        ->has('chats.items', 7)
        ->where('chats.items.0.title', 'Chat 8')
        ->where('chats.hasMore', true));
});

it('keeps the favorites and chats of a colleague out and the invite from a member', function (): void {
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    favoriteFor($this->user, $this->workspace, Company::factory()->for($this->workspace)->create(), 1);
    frameChats($this->user, $this->workspace, 1);

    $this->actingAs($member)->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page
        ->where('frame.canInvite', false)
        ->where('favorites', [])
        ->where('chats.items', []));
});

it('creates, renames and deletes a folder', function (): void {
    $this->post("{$this->frame}/folders", ['name' => ' Renewals '])->assertRedirect();
    $folder = Favorite::query()->folders()->sole();
    expect($folder)->name->toBe('Renewals')->user_id->toBe($this->user->getKey())->workspace_id->toBe($this->workspace->getKey());

    $this->put("{$this->frame}/folders/{$folder->id}", ['name' => 'Key accounts'])->assertRedirect();
    expect($folder->refresh()->name)->toBe('Key accounts');

    $this->put("{$this->frame}/folders/{$folder->id}", ['name' => ' '])->assertSessionHasErrors('name');
    expect($folder->refresh()->name)->toBe('Key accounts');

    $this->delete("{$this->frame}/folders/{$folder->id}")->assertRedirect();
    expect(Favorite::query()->folders()->exists())->toBeFalse();
});

it('moves a favorite after another one and into a folder, then removes it', function (): void {
    [$first, $second, $third] = collect([1, 2, 3])->map(fn (int $position): Favorite => favoriteFor($this->user, $this->workspace, Company::factory()->for($this->workspace)->create(), $position))->all();
    $folder = favoriteFolderFor($this->user, $this->workspace, 'Renewals', 4);

    $this->put("{$this->frame}/favorites/{$first->id}", ['folder' => null, 'after' => $second->id, 'before' => null])->assertRedirect();
    expect(favoriteOrder($this->user, $this->workspace))->toBe([$second->id, $first->id, $third->id, $folder->id]);

    $this->put("{$this->frame}/favorites/{$first->id}", ['folder' => $folder->id])->assertRedirect();
    expect(favoriteOrder($this->user, $this->workspace, $folder))->toBe([$first->id]);

    $this->delete("{$this->frame}/favorites/{$first->id}")->assertRedirect();
    expect(favoriteOrder($this->user, $this->workspace, $folder))->toBe([]);
});

it('hides the favorites and folders of a colleague and of another workspace', function (): void {
    $colleague = User::factory()->create();
    $this->workspace->users()->attach($colleague, ['role' => WorkspaceRole::Member->value]);
    $elsewhere = Workspace::factory()->create();
    $elsewhere->users()->attach($this->user, ['role' => WorkspaceRole::Member->value]);
    $mine = favoriteFor($this->user, $this->workspace, Company::factory()->for($this->workspace)->create(), 1);

    foreach ([[$colleague, $this->workspace], [$this->user, $elsewhere]] as [$owner, $workspace]) {
        $favorite = favoriteFor($owner, $workspace, Company::factory()->for($workspace)->create(), 1);
        $folder = favoriteFolderFor($owner, $workspace, 'Theirs', 2);

        $this->put("{$this->frame}/favorites/{$favorite->id}", ['folder' => null])->assertNotFound();
        $this->delete("{$this->frame}/favorites/{$favorite->id}")->assertNotFound();
        $this->put("{$this->frame}/favorites/{$mine->id}", ['folder' => $folder->id])->assertNotFound();
        $this->put("{$this->frame}/folders/{$folder->id}", ['name' => 'Mine'])->assertNotFound();
        $this->delete("{$this->frame}/folders/{$folder->id}")->assertNotFound();

        expect($favorite->fresh())->not->toBeNull()->and($folder->fresh()->name)->toBe('Theirs')->and($mine->fresh()->parent_id)->toBeNull();
    }
});

it('reads the inbox of the workspace, marks rows and archives one', function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    $elsewhere = Workspace::factory()->create();
    $elsewhere->users()->attach($this->user, ['role' => WorkspaceRole::Member->value]);
    $here = frameNotification($this->user, $this->workspace, 'Import finished');
    $account = frameNotification($this->user, null, 'Password changed');
    $hidden = frameNotification($this->user, $elsewhere, 'Other workspace');

    $this->getJson("{$this->frame}/inbox")
        ->assertJsonPath('unread', 2)
        ->assertJsonPath('announcement', null)
        ->assertJsonPath('days.0.name', 'today')
        ->assertJsonCount(2, 'days.0.rows')
        ->assertDontSee('Other workspace');

    $this->putJson("{$this->frame}/inbox/{$here->id}", ['read' => true])->assertJsonPath('unread', 1);
    $this->putJson("{$this->frame}/inbox/{$here->id}", ['read' => false])->assertJsonPath('unread', 2);
    $this->putJson("{$this->frame}/inbox")->assertJsonPath('unread', 0);
    expect($here->fresh()->read_at)->not->toBeNull()->and($account->fresh()->read_at)->not->toBeNull()->and($hidden->fresh()->read_at)->toBeNull();

    $this->deleteJson("{$this->frame}/inbox/{$here->id}")->assertJsonCount(1, 'days.0.rows')->assertJsonPath('announcement', __('notifications.panel.announcements.archived', ['title' => 'Import finished']));
    expect($here->fresh()->archived_at)->not->toBeNull();
});

it('announces only what arrived since the last read', function (): void {
    $this->travelTo('2026-11-13 10:00:00');
    frameNotification($this->user, $this->workspace, 'Old news');
    $newest = $this->getJson("{$this->frame}/inbox")->json('newest');
    $read = fn (): TestResponse => $this->getJson("{$this->frame}/inbox?since=".urlencode((string) $newest));

    $read()->assertJsonPath('announcement', null);

    $this->travel(1)->minutes();
    frameNotification($this->user, $this->workspace, 'Fresh news');
    $read()->assertJsonPath('announcement', trans_choice('notifications.panel.announce', 1, ['count' => 1]));

    $this->getJson("{$this->frame}/inbox?since=nonsense")->assertJsonValidationErrorFor('since');
});

it('hides a notification of a colleague and of another workspace', function (): void {
    $colleague = User::factory()->create();
    $this->workspace->users()->attach($colleague, ['role' => WorkspaceRole::Member->value]);
    $elsewhere = Workspace::factory()->create();
    $elsewhere->users()->attach($this->user, ['role' => WorkspaceRole::Member->value]);

    foreach ([frameNotification($colleague, $this->workspace, 'Theirs'), frameNotification($this->user, $elsewhere, 'Elsewhere')] as $row) {
        $this->putJson("{$this->frame}/inbox/{$row->id}", ['read' => true])->assertNotFound();
        $this->deleteJson("{$this->frame}/inbox/{$row->id}")->assertNotFound();

        expect($row->fresh())->read_at->toBeNull()->archived_at->toBeNull();
    }
});

it('shares and denies a requested email and leaves the outcome in the row', function (bool $approve, string $status, string $label): void {
    $request = pendingEmailAccessRequest($this->user, $this->workspace, 'June renewal', 'Dana Whitfield', attributes: ['tier_requested' => 'subject']);

    $this->getJson("{$this->frame}/inbox")->assertJsonPath('pending', 1)->assertJsonPath('requests.0.id', $request->id);

    $this->putJson("{$this->frame}/requests/email_access/{$request->id}", ['approve' => $approve])
        ->assertJsonPath('inbox.pending', 0)
        ->assertJsonPath('decided.id', $request->id)
        ->assertJsonPath('decided.outcome.label', $label)
        ->assertJsonPath('decided.outcome.isGood', $approve);

    expect($request->refresh()->status->value)->toBe($status);
})->with([
    'share' => [true, 'approved', 'Shared'],
    'deny' => [false, 'denied', 'Denied'],
]);

it('refuses to decide a request of a colleague, one that needs a review and one of an unknown kind', function (): void {
    $colleague = User::factory()->create();
    $this->workspace->users()->attach($colleague, ['role' => WorkspaceRole::Member->value]);
    $theirs = pendingEmailAccessRequest($colleague, $this->workspace, 'June renewal', 'Dana Whitfield', attributes: ['tier_requested' => 'subject']);
    $full = pendingEmailAccessRequest($this->user, $this->workspace, 'Contract', 'Omar Haddad');

    $this->putJson("{$this->frame}/requests/email_access/{$theirs->id}", ['approve' => true])->assertNotFound();
    $this->putJson("{$this->frame}/requests/email_access/{$full->id}", ['approve' => true])->assertForbidden();
    $this->putJson("{$this->frame}/requests/nope/{$full->id}", ['approve' => true])->assertNotFound();

    expect($theirs->refresh()->isOpen())->toBeTrue()->and($full->refresh()->isOpen())->toBeTrue();
});

it('finds records of the workspace only', function (): void {
    $company = Company::factory()->for($this->workspace)->create(['name' => 'Acme <b>Corp</b>']);
    Company::factory()->for(User::factory()->withWorkspace()->create()->currentWorkspace)->create(['name' => 'Acme Elsewhere']);

    $this->getJson("{$this->frame}/search?q=acme")
        ->assertJsonCount(1, 'groups')
        ->assertJsonCount(1, 'groups.0.results')
        ->assertJsonPath('groups.0.results.0.name', 'Acme <b>Corp</b>')
        ->assertJsonPath('groups.0.results.0.url', "{$this->page}/{$company->id}");

    $this->getJson("{$this->frame}/search?q=%20")->assertJsonPath('groups', []);
    $this->getJson("{$this->frame}/search?q=nothing")->assertJsonPath('groups', [])->assertJsonPath('message', __('filament-panels::global-search.no_results_message'));
});

it('draws the page without Livewire or Alpine', function (): void {
    $this->get($this->page)->assertOk()->assertDontSee('livewire.', false)->assertDontSee('wire:snapshot', false)->assertDontSee('x-data', false);
});

it('offers the setup guide until somebody dismisses it, and only to those who may change the workspace', function (): void {
    People::factory()->for($this->workspace)->create(['creation_source' => CreationSource::WEB]);
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $guide = fn (): mixed => $this->get($this->page)->assertOk()->inertiaProps('guide');

    expect(collect($guide()['steps'])->pluck('isDone', 'key')->all())->toBe(['first_record' => true, 'sync_email' => false, 'ask_rela' => false, 'import' => false, 'invite' => true])
        ->and($guide()['hasSampleData'])->toBeFalse();

    $this->actingAs($member);
    expect($guide())->toBeNull();
    $this->delete("{$this->frame}/guide")->assertForbidden();

    $this->actingAs($this->user)->from($this->page)->delete("{$this->frame}/guide")->assertRedirect($this->page);
    expect($guide())->toBeNull();
});

it('removes the sample data and returns to the page it was asked from, or home for another site', function (): void {
    $sample = Company::factory()->for($this->workspace)->create(['creation_source' => CreationSource::SAMPLE]);
    $own = Company::factory()->for($this->workspace)->create(['creation_source' => CreationSource::WEB]);
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('guide.hasSampleData', true)->where('guide.canRemoveSampleData', true));

    $this->actingAs($member)->from($this->page)->delete("{$this->frame}/sample-data")->assertForbidden();
    expect($sample->fresh()->trashed())->toBeFalse();

    $this->actingAs($this->user)->from("{$this->page}/{$sample->id}")->delete("{$this->frame}/sample-data")->assertRedirect("{$this->page}/{$sample->id}");
    expect($sample->fresh()->trashed())->toBeTrue()->and($own->fresh()->trashed())->toBeFalse();

    $this->get("{$this->page}/{$sample->id}")->assertOk();

    $this->from('https://evil.example/x')->delete("{$this->frame}/sample-data", headers: ['X-Inertia' => 'true'])->assertHeader('X-Inertia-Location', Dashboard::getUrl(tenant: $this->workspace));
});

it('invites several people at once and says who could not be invited', function (): void {
    Mail::fake();
    expect($this->getJson("{$this->frame}/invitations/create")->assertOk()->assertJsonPath('role', 'member')->json('roles.*.value'))->toBe(['admin', 'member', 'viewer']);

    $told = $this->postJson("{$this->frame}/invitations", ['emails' => 'dana@example.com, omar@example.com nonsense', 'role' => 'viewer'])->assertOk()->json('*.status');
    expect($told)->toBe(['success', 'warning'])
        ->and(WorkspaceInvitation::query()->oldest('email')->pluck('role', 'email')->all())->toBe(['dana@example.com' => 'viewer', 'omar@example.com' => 'viewer']);

    $this->postJson("{$this->frame}/invitations", ['emails' => ' , ', 'role' => 'owner'])->assertJsonValidationErrors(['emails', 'role']);
});

it('keeps the invitations from a member who may not invite', function (): void {
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $this->actingAs($member);

    $this->getJson("{$this->frame}/invitations/create")->assertForbidden();
    $this->postJson("{$this->frame}/invitations", ['emails' => 'dana@example.com', 'role' => 'member'])->assertForbidden();
    expect(WorkspaceInvitation::query()->exists())->toBeFalse();
});

it('shows a waiting invitation, declines it and joins the next one', function (): void {
    $invite = fn (string $workspace, string $email): WorkspaceInvitation => WorkspaceInvitation::factory()->for(Workspace::factory()->create(['name' => $workspace]))->create(['email' => $email, 'role' => WorkspaceRole::Member->value]);
    $first = $invite('Harbor', Str::upper($this->user->email));
    $this->travel(1)->minutes();
    $second = $invite('Lakeside', $this->user->email);
    $theirs = $invite('Elsewhere', 'someone@example.com');
    $shown = fn (): mixed => $this->get($this->page)->assertOk()->inertiaProps('invitation.id');

    expect($shown())->toBe($first->id);
    $this->deleteJson("{$this->frame}/pending-invitations/{$first->id}")->assertJsonPath('notice.status', 'success');
    expect($shown())->toBe($second->id);

    $this->putJson("{$this->frame}/pending-invitations/{$theirs->id}")->assertJsonPath('notice.status', 'danger');
    $this->putJson("{$this->frame}/pending-invitations/{$first->id}")->assertJsonPath('notice.status', 'danger');
    $this->putJson("{$this->frame}/pending-invitations/{$second->id}")->assertJsonPath('url', fn (string $url): bool => str_contains($url, $second->workspace->slug));

    expect($this->user->fresh()->belongsToWorkspace($second->workspace))->toBeTrue()
        ->and($this->user->fresh()->belongsToWorkspace($theirs->workspace))->toBeFalse()
        ->and($theirs->fresh())->not->toBeNull();
});

it('tells every member when the workspace will be deleted and lets only the owner keep it', function (): void {
    $this->workspace->forceFill(['scheduled_deletion_at' => now()->addDays(14)])->save();
    $member = User::factory()->create();
    $this->workspace->users()->attach($member, ['role' => WorkspaceRole::Member->value]);
    $canCancel = fn (bool $expected): TestResponse => $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->has('frame.deletion.text')->where('frame.deletion.canCancel', $expected));

    $this->actingAs($member);
    $canCancel(false);
    $this->deleteJson("{$this->frame}/deletion")->assertJsonPath('status', 'danger');
    expect($this->workspace->refresh()->scheduled_deletion_at)->not->toBeNull();

    $this->actingAs($this->user);
    $canCancel(true);
    $this->deleteJson("{$this->frame}/deletion")->assertJsonPath('status', 'success');
    $this->get($this->page)->assertInertia(fn (AssertableInertia $page): AssertableInertia => $page->where('frame.deletion', null));
});

it('says what another page left behind once, on a page the member opens', function (): void {
    $version = $this->get($this->page)->inertiaPage()['version'];
    FilamentNotification::make()->title('View deleted')->success()->send();
    resolve(NotificationMailbox::class)->flush();

    $load = fn (): mixed => $this->get($this->page)->assertOk()->inertiaPage()['flash'] ?? [];

    $this->get($this->page, ['X-Inertia' => 'true', 'X-Inertia-Version' => $version])->assertOk()->assertJsonMissingPath('flash.waiting');
    $this->get($this->page, ['Purpose' => 'prefetch'])->assertOk();
    expect($load()['waiting'][0]['title'])->toBe('View deleted')->and($load())->toBe([]);
});

it('opens as a document of its own from a page of the old panel', function (): void {
    $this->get($this->page, ['X-Livewire-Navigate' => '1'])->assertNoContent();
});

it('sends the new token to a page that still holds an old one', function (): void {
    $this->app->detectEnvironment(fn (): string => 'local');
    $markRead = fn (string $token): TestResponse => $this->putJson("{$this->frame}/inbox", headers: ['X-CSRF-TOKEN' => $token]);

    $token = $markRead('old')->assertStatus(419)->json('token');

    $markRead($token)->assertOk();
});

it('asks the browser for its time zone only while the member has none', function (): void {
    $asked = fn (): mixed => $this->get($this->page)->assertOk()->inertiaProps('frame.timezoneUrl');
    $this->user->forceFill(['timezone' => null])->save();
    expect($asked())->toBe(route('filament.app.timezone.sync'));

    $this->user->forceFill(['timezone' => 'Asia/Yerevan'])->save();
    expect($asked())->toBeNull();
});

it('reports an error from the script of a page, also before sign-in, and stops a page that repeats it', function (): void {
    Exceptions::fake();
    auth()->logout();
    $error = ['message' => 'TypeError: x is undefined', 'page' => 'Records/Show', 'stack' => 'TypeError: x is undefined at open (Show.js:1:2)'];
    $tell = fn (array $changes = []): TestResponse => $this->postJson(route('filament.app.page-errors.store'), [...$error, ...$changes]);

    $tell()->assertNoContent();
    $tell(['stack' => str_repeat('a', 5001)])->assertJsonValidationErrors('stack');
    $tell(['message' => ''])->assertJsonValidationErrors('message');

    Exceptions::assertReportedCount(1);
    Exceptions::assertReported(fn (ReactPageException $reported): bool => $reported->getMessage() === $error['message'] && $reported->context() === ['page' => $error['page'], 'stack' => $error['stack']]);

    foreach (range(1, 17) as $ignored) {
        $tell()->assertNoContent();
    }

    $tell()->assertTooManyRequests();
});

it('hides the frame routes from a workspace that is not on the list and from a stranger', function (): void {
    $stranger = User::factory()->withWorkspace()->create();
    config()->set('relaticle.features.react_pages', [$this->workspace->getKey(), $stranger->current_workspace_id]);
    $this->actingAs($stranger);

    foreach (callFrameRoutes($this->frame) as $response) {
        $response->assertNotFound();
    }

    config()->set('relaticle.features.react_pages', []);
    $this->actingAs($this->user);

    foreach (callFrameRoutes($this->frame) as $response) {
        $response->assertGone();
    }
});

it('sends a signed-out visitor and an unverified member away from the frame routes', function (): void {
    $this->user->forceFill(['email_verified_at' => null])->save();

    foreach (callFrameRoutes($this->frame) as $response) {
        $response->assertRedirect(Filament::getPanel('app')->getEmailVerificationPromptUrl());
    }

    auth()->logout();

    foreach (callFrameRoutes($this->frame) as $response) {
        $response->assertRedirect(Filament::getPanel('app')->getLoginUrl());
    }
});
