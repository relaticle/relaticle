<?php

declare(strict_types=1);

use App\Models\User;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Str;
use Relaticle\EmailIntegration\Actions\StoreEmailAction;
use Relaticle\EmailIntegration\Data\MailDeltaResult;
use Relaticle\EmailIntegration\Enums\EmailAccountStatus;
use Relaticle\EmailIntegration\Enums\EmailDirection;
use Relaticle\EmailIntegration\Enums\EmailFolder;
use Relaticle\EmailIntegration\Exceptions\MailHistoryExpired;
use Relaticle\EmailIntegration\Exceptions\MailMessageUnresolved;
use Relaticle\EmailIntegration\Jobs\IncrementalEmailSyncJob;
use Relaticle\EmailIntegration\Jobs\StoreEmailJob;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\Email;
use Relaticle\EmailIntegration\Services\Contracts\MailServiceFactoryInterface;
use Relaticle\EmailIntegration\Services\Factories\MicrosoftGraphServiceFactory;
use Relaticle\EmailIntegration\Services\MicrosoftGraphMailService;
use Relaticle\EmailIntegration\Support\EmailAddressHeaderParser;

mutates(MicrosoftGraphMailService::class);
mutates(MicrosoftGraphServiceFactory::class);
mutates(EmailAddressHeaderParser::class);

beforeEach(function (): void {
    config()->set('services.azure.client_id', 'azure-client-id');
    config()->set('services.azure.client_secret', 'azure-client-secret');
    config()->set('services.azure.tenant', 'common');

    // Prevent the ConnectedAccountObserver from running InitialEmailSyncJob synchronously
    // during account creation, which would issue unfaked Graph requests.
    Bus::fake();
});

function makeAzureAccount(): ConnectedAccount
{
    $user = User::factory()->withWorkspace()->create();

    return ConnectedAccount::factory()
        ->azure()
        ->for($user)
        ->create([
            'workspace_id' => $user->currentWorkspace->getKey(),
            'access_token' => 'access',
            'refresh_token' => 'refresh',
            'token_expires_at' => now()->addHour(),
        ]);
}

/**
 * @param  array<string, string>  $cursors
 */
function microsoftMailCursor(array $cursors = []): string
{
    return json_encode([
        'v' => 2,
        'cursors' => $cursors === [] ? [
            'inbox-folder-id' => graphFolderDeltaUrl('inbox-folder-id').'?$deltatoken=INBOX',
            'sent-folder-id' => graphFolderDeltaUrl('sent-folder-id').'?$deltatoken=SENT',
        ] : $cursors,
    ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_SLASHES);
}

function graphFolderDeltaUrl(string $folderId): string
{
    return "https://graph.microsoft.com/v1.0/me/mailFolders/{$folderId}/messages/delta";
}

/**
 * @param  list<array{id: string, childFolderCount?: int}>  $topLevel
 * @param  array<string, list<array{id: string, childFolderCount?: int}>>  $children
 * @return array<string, mixed>
 */
function graphMailFolderFakes(?array $topLevel = null, array $children = []): array
{
    $fakes = graphWellKnownFolderFakes([
        'junkemail' => ['id' => 'junk-folder-id'],
        'deleteditems' => ['id' => 'deleted-folder-id'],
        'outbox' => ['id' => 'outbox-folder-id'],
        'conversationhistory' => ['id' => 'history-folder-id'],
        'clutter' => ['id' => 'clutter-folder-id'],
    ]);

    $fakes['https://graph.microsoft.com/v1.0/me/mailFolders/syncissues?*'] = Http::response('', 404);
    $fakes['https://graph.microsoft.com/v1.0/me/mailFolders?*'] = Http::response(['value' => $topLevel ?? [
        ['id' => 'clutter-folder-id'],
        ['id' => 'deleted-folder-id', 'childFolderCount' => 1],
        ['id' => 'drafts-folder-id'],
        ['id' => 'inbox-folder-id'],
        ['id' => 'junk-folder-id'],
        ['id' => 'sent-folder-id'],
    ]]);

    foreach ($children as $parentId => $folders) {
        $fakes["https://graph.microsoft.com/v1.0/me/mailFolders/{$parentId}/childFolders?*"] = Http::response(['value' => $folders]);
    }

    return $fakes;
}

/**
 * @param  array<string, array{id: string, displayName?: string}>  $overrides
 * @return array<string, mixed>
 */
function graphWellKnownFolderFakes(array $overrides = []): array
{
    $folders = [
        'inbox' => ['id' => 'inbox-folder-id', 'displayName' => 'Inbox'],
        'drafts' => ['id' => 'drafts-folder-id', 'displayName' => 'Drafts'],
        'sentitems' => ['id' => 'sent-folder-id', 'displayName' => 'Sent Items'],
        ...$overrides,
    ];

    $fakes = [];

    foreach ($folders as $wellKnownName => $folder) {
        $fakes["https://graph.microsoft.com/v1.0/me/mailFolders/{$wellKnownName}"] = Http::response($folder);
        $fakes["https://graph.microsoft.com/v1.0/me/mailFolders/{$wellKnownName}?*"] = Http::response($folder);
    }

    return $fakes;
}

/**
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function graphMessagePayload(array $overrides = []): array
{
    return [
        'id' => 'MSG1',
        'internetMessageId' => '<rfc-abc@example.com>',
        'conversationId' => 'thread-1',
        'subject' => 'Hello',
        'bodyPreview' => 'Hi there',
        'receivedDateTime' => '2026-01-15T10:00:00Z',
        'isRead' => false,
        'hasAttachments' => false,
        'parentFolderId' => 'inbox-folder-id',
        'from' => ['emailAddress' => ['address' => 'sender@example.com', 'name' => 'Sender']],
        'toRecipients' => [['emailAddress' => ['address' => 'a@example.com', 'name' => 'Me']]],
        'ccRecipients' => [],
        'bccRecipients' => [],
        'body' => ['contentType' => 'html', 'content' => '<p>Hi</p>'],
        ...$overrides,
    ];
}

it('backfills Inbox, Sent Items, then every other folder and returns a cursor per folder', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        ...graphMailFolderFakes([
            ['id' => 'clients-folder-id'],
            ['id' => 'drafts-folder-id'],
            ['id' => 'inbox-folder-id'],
            ['id' => 'sent-folder-id'],
        ]),
        graphFolderDeltaUrl('inbox-folder-id').'?$select=id,isRead' => Http::response([
            'value' => [['id' => 'IN1', 'isRead' => false]],
            '@odata.deltaLink' => graphFolderDeltaUrl('inbox-folder-id').'?$deltatoken=INBOX',
        ]),
        graphFolderDeltaUrl('sent-folder-id').'?$select=id,isRead' => Http::response([
            'value' => [['id' => 'SE1', 'isRead' => true]],
            '@odata.deltaLink' => graphFolderDeltaUrl('sent-folder-id').'?$deltatoken=SENT',
        ]),
        graphFolderDeltaUrl('clients-folder-id').'?$select=id,isRead' => Http::response([
            'value' => [['id' => 'CL1', 'isRead' => true]],
            '@odata.deltaLink' => graphFolderDeltaUrl('clients-folder-id').'?$deltatoken=CLIENTS',
        ]),
    ]);

    $service = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount());

    $inboxPage = $service->initialBackfill();

    expect($inboxPage->cursor)->toBeNull()
        ->and($inboxPage->messageIds->all())->toEqual(['IN1'])
        ->and($inboxPage->nextPageToken)->not->toBeNull();

    Http::assertNotSent(fn (Request $r): bool => str_contains((string) $r->url(), '/sent-folder-id/messages/delta'));

    $sentPage = $service->initialBackfill(null, $inboxPage->nextPageToken);

    expect($sentPage->cursor)->toBeNull()
        ->and($sentPage->messageIds->all())->toEqual(['SE1']);

    $clientsPage = $service->initialBackfill(null, $sentPage->nextPageToken);

    expect($clientsPage->nextPageToken)->toBeNull()
        ->and($clientsPage->messageIds->all())->toEqual(['CL1'])
        ->and($clientsPage->cursor)->toBe(microsoftMailCursor([
            'inbox-folder-id' => graphFolderDeltaUrl('inbox-folder-id').'?$deltatoken=INBOX',
            'sent-folder-id' => graphFolderDeltaUrl('sent-folder-id').'?$deltatoken=SENT',
            'clients-folder-id' => graphFolderDeltaUrl('clients-folder-id').'?$deltatoken=CLIENTS',
        ]));

    Http::assertNotSent(fn (Request $r): bool => str_contains((string) $r->url(), '/drafts-folder-id/messages/delta'));
});

it('never lists mail from drafts, junk, clutter, deleted items, or a folder inside them', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        ...graphMailFolderFakes(),
        graphFolderDeltaUrl('inbox-folder-id').'*' => Http::response([
            'value' => [],
            '@odata.deltaLink' => graphFolderDeltaUrl('inbox-folder-id').'?$deltatoken=FRESH',
        ]),
        graphFolderDeltaUrl('sent-folder-id').'*' => Http::response([
            'value' => [],
            '@odata.deltaLink' => graphFolderDeltaUrl('sent-folder-id').'?$deltatoken=FRESH',
        ]),
    ]);

    $delta = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->fetchDelta(microsoftMailCursor());

    expect(array_keys(json_decode($delta->newCursor, true)['cursors']))->toEqual(['inbox-folder-id', 'sent-folder-id']);

    Http::assertNotSent(fn (Request $r): bool => str_contains((string) $r->url(), '/deleted-folder-id/childFolders'));
});

it('syncs a folder nested inside the inbox', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        ...graphMailFolderFakes(
            [['id' => 'inbox-folder-id', 'childFolderCount' => 1], ['id' => 'sent-folder-id']],
            ['inbox-folder-id' => [['id' => 'receipts-folder-id']]],
        ),
        graphFolderDeltaUrl('inbox-folder-id').'*' => Http::response([
            'value' => [],
            '@odata.deltaLink' => graphFolderDeltaUrl('inbox-folder-id').'?$deltatoken=FRESH',
        ]),
        graphFolderDeltaUrl('sent-folder-id').'*' => Http::response([
            'value' => [],
            '@odata.deltaLink' => graphFolderDeltaUrl('sent-folder-id').'?$deltatoken=FRESH',
        ]),
        graphFolderDeltaUrl('receipts-folder-id').'?$select=id,isRead' => Http::response([
            'value' => [['id' => 'RC1', 'isRead' => false]],
            '@odata.deltaLink' => graphFolderDeltaUrl('receipts-folder-id').'?$deltatoken=RECEIPTS',
        ]),
    ]);

    $delta = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->fetchDelta(microsoftMailCursor());

    expect($delta->messageIds->all())->toEqual(['RC1'])
        ->and(json_decode($delta->newCursor, true)['cursors']['receipts-folder-id'])
        ->toBe(graphFolderDeltaUrl('receipts-folder-id').'?$deltatoken=RECEIPTS');
});

it('caps a newly found folder at initial_days and forgets a folder that is gone', function (): void {
    config()->set('email-integration.sync.initial_days', 30);

    Http::preventStrayRequests();
    Http::fake([
        ...graphMailFolderFakes([['id' => 'inbox-folder-id'], ['id' => 'new-folder-id']]),
        graphFolderDeltaUrl('inbox-folder-id').'*' => Http::response([
            'value' => [],
            '@odata.deltaLink' => graphFolderDeltaUrl('inbox-folder-id').'?$deltatoken=FRESH',
        ]),
        graphFolderDeltaUrl('new-folder-id').'*' => Http::response([
            'value' => [['id' => 'NW1']],
            '@odata.deltaLink' => graphFolderDeltaUrl('new-folder-id').'?$deltatoken=NEW',
        ]),
    ]);

    $delta = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->fetchDelta(microsoftMailCursor());

    expect($delta->messageIds->all())->toEqual(['NW1'])
        ->and(array_keys(json_decode($delta->newCursor, true)['cursors']))->toEqual(['inbox-folder-id', 'new-folder-id']);

    Http::assertSent(fn (Request $r): bool => str_contains((string) $r->url(), '/new-folder-id/messages/delta')
        && str_contains(urldecode((string) $r->url()), 'receivedDateTime ge'));
});

it('returns one backfill page and does not follow @odata.nextLink', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        ...graphMailFolderFakes(),
        graphFolderDeltaUrl('inbox-folder-id').'?$select=id,isRead' => Http::response([
            'value' => [
                ['id' => 'AAA1'],
            ],
            '@odata.nextLink' => graphFolderDeltaUrl('inbox-folder-id').'?$skiptoken=NEXT',
        ]),
    ]);

    $result = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->initialBackfill();

    expect($result->messageIds->all())->toEqual(['AAA1'])
        ->and($result->nextPageToken)->toContain('$skiptoken=NEXT')
        ->and($result->cursor)->toBeNull();

    Http::assertNotSent(fn (Request $r): bool => str_contains((string) $r->url(), 'skiptoken'));
});

it('applies the optional initial_days cap as a receivedDateTime filter', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        ...graphMailFolderFakes(),
        graphFolderDeltaUrl('inbox-folder-id').'*' => Http::response([
            'value' => [],
            '@odata.deltaLink' => graphFolderDeltaUrl('inbox-folder-id').'?$deltatoken=INBOX',
        ]),
    ]);

    resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->initialBackfill(90);

    Http::assertSent(fn (Request $r): bool => str_contains((string) $r->url(), '/inbox-folder-id/messages/delta')
        && $r->data()['$select'] === 'id,isRead'
        && str_starts_with($r->data()['$filter'], 'receivedDateTime ge '));
});

it('applies the same receivedDateTime filter when the next folder backfill starts', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        ...graphMailFolderFakes(),
        graphFolderDeltaUrl('inbox-folder-id').'*' => Http::response([
            'value' => [],
            '@odata.deltaLink' => graphFolderDeltaUrl('inbox-folder-id').'?$deltatoken=INBOX',
        ]),
        graphFolderDeltaUrl('sent-folder-id').'*' => Http::response([
            'value' => [],
            '@odata.deltaLink' => graphFolderDeltaUrl('sent-folder-id').'?$deltatoken=SENT',
        ]),
    ]);

    $service = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount());
    $inboxPage = $service->initialBackfill(90);

    $service->initialBackfill(90, $inboxPage->nextPageToken);

    Http::assertSent(fn (Request $r): bool => str_contains((string) $r->url(), '/sent-folder-id/messages/delta')
        && str_contains(urldecode((string) $r->url()), 'receivedDateTime ge'));
});

it('paginates delta with @odata.nextLink and surfaces new + read ids + new cursor', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        ...graphMailFolderFakes(),
        graphFolderDeltaUrl('inbox-folder-id').'?$deltatoken=OLD' => Http::response([
            'value' => [
                ['id' => 'AAA1', 'isRead' => false],
            ],
            '@odata.nextLink' => graphFolderDeltaUrl('inbox-folder-id').'?$skiptoken=NEXT',
        ]),
        graphFolderDeltaUrl('inbox-folder-id').'?$skiptoken=NEXT' => Http::response([
            'value' => [
                ['id' => 'AAA2', 'isRead' => true],
            ],
            '@odata.deltaLink' => graphFolderDeltaUrl('inbox-folder-id').'?$deltatoken=FRESH',
        ]),
        graphFolderDeltaUrl('sent-folder-id').'?$deltatoken=SENT-OLD' => Http::response([
            'value' => [
                ['id' => 'SE1', 'isRead' => true],
            ],
            '@odata.deltaLink' => graphFolderDeltaUrl('sent-folder-id').'?$deltatoken=SENT-FRESH',
        ]),
    ]);

    $service = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount());

    $delta = $service->fetchDelta(microsoftMailCursor([
        'inbox-folder-id' => graphFolderDeltaUrl('inbox-folder-id').'?$deltatoken=OLD',
        'sent-folder-id' => graphFolderDeltaUrl('sent-folder-id').'?$deltatoken=SENT-OLD',
    ]));

    expect($delta->messageIds->all())->toEqual(['AAA1', 'AAA2', 'SE1'])
        ->and($delta->readMessageIds->all())->toEqual(['AAA2', 'SE1'])
        ->and($delta->unreadMessageIds->all())->toEqual(['AAA1'])
        ->and($delta->newCursor)->toBe(microsoftMailCursor([
            'inbox-folder-id' => graphFolderDeltaUrl('inbox-folder-id').'?$deltatoken=FRESH',
            'sent-folder-id' => graphFolderDeltaUrl('sent-folder-id').'?$deltatoken=SENT-FRESH',
        ]));
});

/**
 * @return list<string>
 */
function graphFolderResolutionPaths(): array
{
    return Http::recorded()
        ->map(fn (array $pair): string => parse_url((string) $pair[0]->url(), PHP_URL_PATH) ?: '')
        ->filter(fn (string $path): bool => preg_match('#/me/mailFolders/(inbox|drafts|sentitems|junkemail|deleteditems|outbox|conversationhistory|clutter|syncissues)$#', $path) === 1)
        ->values()
        ->all();
}

/**
 * @return array<string, mixed>
 */
function graphIdleMailboxFakes(): array
{
    return [
        ...graphMailFolderFakes(),
        graphFolderDeltaUrl('inbox-folder-id').'?*' => Http::response(['value' => [], '@odata.deltaLink' => graphFolderDeltaUrl('inbox-folder-id').'?$deltatoken=INBOX2']),
        graphFolderDeltaUrl('sent-folder-id').'?*' => Http::response(['value' => [], '@odata.deltaLink' => graphFolderDeltaUrl('sent-folder-id').'?$deltatoken=SENT2']),
    ];
}

function runIncrementalMailSync(ConnectedAccount $account): void
{
    $account->update(['status' => EmailAccountStatus::ACTIVE, 'sync_cursor' => microsoftMailCursor()]);

    (new IncrementalEmailSyncJob($account->fresh()))->handle(resolve(MailServiceFactoryInterface::class));
}

it('resolves the well-known folders once per mailbox, not once per sync job', function (): void {
    Http::preventStrayRequests();
    Http::fake(graphIdleMailboxFakes());
    $account = makeAzureAccount();

    runIncrementalMailSync($account);
    $firstRun = count(graphFolderResolutionPaths());

    runIncrementalMailSync($account);

    expect($firstRun)->toBe(9)
        ->and(graphFolderResolutionPaths())->toHaveCount(9);
});

it('does not ask again for a folder the mailbox does not have', function (): void {
    Http::preventStrayRequests();
    Http::fake(graphIdleMailboxFakes());
    $account = makeAzureAccount();

    resolve(MicrosoftGraphServiceFactory::class)->make($account)->fetchDelta(microsoftMailCursor());
    resolve(MicrosoftGraphServiceFactory::class)->make($account)->fetchDelta(microsoftMailCursor());

    $syncIssuesRequests = array_filter(graphFolderResolutionPaths(), fn (string $path): bool => str_ends_with($path, '/syncissues'));

    expect($syncIssuesRequests)->toHaveCount(1);
});

it('never reads another mailbox\'s cached folder ids', function (): void {
    Http::preventStrayRequests();
    Http::fake(graphIdleMailboxFakes());
    $first = makeAzureAccount();
    $second = makeAzureAccount();

    resolve(MicrosoftGraphServiceFactory::class)->make($first)->fetchDelta(microsoftMailCursor());
    resolve(MicrosoftGraphServiceFactory::class)->make($second)->fetchDelta(microsoftMailCursor());

    expect(graphFolderResolutionPaths())->toHaveCount(18);
});

it('resolves the folders for a message without extra requests once the mailbox is cached', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        ...graphWellKnownFolderFakes(),
        'https://graph.microsoft.com/v1.0/me/messages/*' => Http::response(graphMessagePayload()),
    ]);
    $account = makeAzureAccount();

    resolve(MicrosoftGraphServiceFactory::class)->make($account)->fetchMessage('MSG1');
    resolve(MicrosoftGraphServiceFactory::class)->make($account)->fetchMessage('MSG1');

    expect(graphFolderResolutionPaths())->toHaveCount(3);
});

it('throws MailHistoryExpired when Graph returns 410 for a folder delta', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        ...graphMailFolderFakes(),
        graphFolderDeltaUrl('inbox-folder-id').'?$deltatoken=EXPIRED' => Http::response('', 410),
    ]);

    $service = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount());

    expect(fn (): MailDeltaResult => $service->fetchDelta(microsoftMailCursor([
        'inbox-folder-id' => graphFolderDeltaUrl('inbox-folder-id').'?$deltatoken=EXPIRED',
    ])))->toThrow(MailHistoryExpired::class);
});

it('throws MailHistoryExpired for a cursor that holds only Inbox and Sent Items by name', function (): void {
    Http::preventStrayRequests();

    $service = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount());

    expect(fn (): MailDeltaResult => $service->fetchDelta(json_encode([
        'v' => 1,
        'cursors' => [
            'inbox' => 'https://graph.microsoft.com/v1.0/me/mailFolders/inbox/messages/delta?$deltatoken=INBOX',
            'sentitems' => 'https://graph.microsoft.com/v1.0/me/mailFolders/sentitems/messages/delta?$deltatoken=SENT',
        ],
    ], JSON_THROW_ON_ERROR)))->toThrow(MailHistoryExpired::class);
});

it('throws MailHistoryExpired for a legacy all-folder /me/messages/delta cursor', function (): void {
    Http::preventStrayRequests();

    $service = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount());

    expect(fn (): MailDeltaResult => $service->fetchDelta('https://graph.microsoft.com/v1.0/me/messages/delta?$deltatoken=TKN'))
        ->toThrow(MailHistoryExpired::class);
});

it('drops a Graph display name that is only the email address', function (): void {
    Http::fake([
        ...graphWellKnownFolderFakes(),
        'https://graph.microsoft.com/v1.0/me/messages/NAME1*' => Http::response(graphMessagePayload([
            'id' => 'NAME1',
            'from' => ['emailAddress' => ['address' => 'support@escrow.com', 'name' => 'support@escrow.com']],
            'toRecipients' => [['emailAddress' => ['address' => 'owner@example.com', 'name' => 'Owner']]],
        ])),
    ]);

    $email = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->fetchMessage('NAME1');

    $from = collect($email->participants)->firstWhere('role', 'from');

    expect($from)->not->toBeNull()
        ->and($from['email_address'])->toBe('support@escrow.com')
        ->and($from['name'])->toBeNull();
});

it('lists Graph replyTo addresses as reply_to participants', function (): void {
    Http::fake([
        ...graphWellKnownFolderFakes(),
        'https://graph.microsoft.com/v1.0/me/messages/FORM1*' => Http::response(graphMessagePayload([
            'id' => 'FORM1',
            'from' => ['emailAddress' => ['address' => 'noreply@forms.example', 'name' => 'Forms']],
            'replyTo' => [['emailAddress' => ['address' => 'polly@5forests.example', 'name' => 'Polly Hammond']]],
        ])),
    ]);

    $email = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->fetchMessage('FORM1');

    expect(collect($email->participants)->where('role', 'reply_to')->values()->all())
        ->toBe([['role' => 'reply_to', 'email_address' => 'polly@5forests.example', 'name' => 'Polly Hammond']]);
});

it('maps a Graph drafts-folder message as an inbound draft', function (): void {
    Http::fake([
        ...graphWellKnownFolderFakes(),
        'https://graph.microsoft.com/v1.0/me/messages/DRAFT1*' => Http::response(graphMessagePayload([
            'id' => 'DRAFT1',
            'internetMessageId' => '<draft@example.com>',
            'conversationId' => 'thread-draft',
            'subject' => 'Unsent',
            'bodyPreview' => 'Still writing',
            'isRead' => true,
            'parentFolderId' => 'drafts-folder-id',
            'from' => ['emailAddress' => ['address' => 'owner@example.com', 'name' => 'Owner']],
            'toRecipients' => [['emailAddress' => ['address' => 'prospect@example.com', 'name' => 'Prospect']]],
            'body' => ['contentType' => 'html', 'content' => '<p>Still writing</p>'],
        ])),
    ]);

    $email = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->fetchMessage('DRAFT1');

    expect($email->direction)->toBe(EmailDirection::INBOUND)
        ->and($email->folder)->toBe(EmailFolder::Drafts);
});

it('maps a localized Graph drafts folder as drafts so unsent mail is excluded', function (): void {
    Http::fake([
        ...graphWellKnownFolderFakes([
            'drafts' => ['id' => 'drafts-folder-id', 'displayName' => 'Entwürfe'],
            'inbox' => ['id' => 'inbox-folder-id', 'displayName' => 'Posteingang'],
            'sentitems' => ['id' => 'sent-folder-id', 'displayName' => 'Gesendete Elemente'],
        ]),
        'https://graph.microsoft.com/v1.0/me/messages/DRAFT1*' => Http::response(graphMessagePayload([
            'id' => 'DRAFT1',
            'internetMessageId' => '<draft@example.com>',
            'conversationId' => 'thread-draft',
            'subject' => 'Unsent pitch',
            'bodyPreview' => 'Still writing',
            'isRead' => true,
            'parentFolderId' => 'drafts-folder-id',
            'from' => ['emailAddress' => ['address' => 'owner@example.com', 'name' => 'Owner']],
            'toRecipients' => [['emailAddress' => ['address' => 'prospect@example.com', 'name' => 'Prospect']]],
            'body' => ['contentType' => 'html', 'content' => '<p>Still writing</p>'],
        ])),
    ]);

    $account = makeAzureAccount();

    $email = resolve(MicrosoftGraphServiceFactory::class)->make($account)->fetchMessage('DRAFT1');

    expect($email->folder)->toBe(EmailFolder::Drafts)
        ->and($email->direction)->toBe(EmailDirection::INBOUND);

    Http::assertSent(fn (Request $r): bool => str_contains((string) $r->url(), '/me/mailFolders/drafts'));

    (new StoreEmailJob($account, 'DRAFT1'))->handle(
        resolve(MailServiceFactoryInterface::class),
        resolve(StoreEmailAction::class),
    );

    expect(Email::query()->where('connected_account_id', $account->id)->count())->toBe(0);
});

it('maps a localized Graph sent items folder as sent', function (): void {
    Http::fake([
        ...graphWellKnownFolderFakes([
            'sentitems' => ['id' => 'sent-folder-id', 'displayName' => 'Gesendete Elemente'],
        ]),
        'https://graph.microsoft.com/v1.0/me/messages/SENT1*' => Http::response(graphMessagePayload([
            'id' => 'SENT1',
            'parentFolderId' => 'sent-folder-id',
        ])),
    ]);

    $email = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->fetchMessage('SENT1');

    expect($email->folder)->toBe(EmailFolder::Sent)
        ->and($email->direction)->toBe(EmailDirection::OUTBOUND);
});

it('marks received mail with a bulk header as bulk mail', function (array $headers, bool $isBulkMail): void {
    Http::fake([
        ...graphWellKnownFolderFakes(),
        'https://graph.microsoft.com/v1.0/me/messages/MSG1*' => Http::response(graphMessagePayload([
            'internetMessageHeaders' => $headers,
        ])),
    ]);

    $email = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->fetchMessage('MSG1');

    expect($email->isBulkMail)->toBe($isBulkMail);

    Http::assertSent(fn (Request $request): bool => str_contains((string) $request->url(), '/me/messages/MSG1')
        && str_contains(urldecode((string) $request->url()), 'internetMessageHeaders'));
})->with([
    'list-unsubscribe' => [[['name' => 'List-Unsubscribe', 'value' => '<https://example.com/u>']], true],
    'precedence bulk' => [[['name' => 'Precedence', 'value' => ' Bulk ']], true],
    'precedence junk' => [[['name' => 'precedence', 'value' => 'junk']], true],
    'precedence list' => [[['name' => 'Precedence', 'value' => 'list']], false],
    'a mailing list id alone' => [[['name' => 'List-Id', 'value' => '<sales.example.com>']], false],
    'an auto reply' => [[['name' => 'Auto-Submitted', 'value' => 'auto-replied']], false],
    'no headers' => [[], false],
]);

it('marks an automatic answer and a delivery report on received mail', function (array $headers, string $from, ?string $automatic): void {
    Http::fake([
        ...graphWellKnownFolderFakes(),
        'https://graph.microsoft.com/v1.0/me/messages/MSG1*' => Http::response(graphMessagePayload([
            'internetMessageHeaders' => $headers,
            'from' => ['emailAddress' => ['address' => $from, 'name' => null]],
        ])),
    ]);

    expect(resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->fetchMessage('MSG1')->automatic)->toBe($automatic);
})->with([
    'an out-of-office note' => [[['name' => 'Auto-Submitted', 'value' => 'auto-replied']], 'lee@northwind.test', 'reply'],
    'a delivery report' => [[['name' => 'Content-Type', 'value' => 'multipart/report; report-type=delivery-status']], 'lee@northwind.test', 'report'],
    'a postmaster notice' => [[], 'postmaster@northwind.test', 'report'],
    'a person' => [[['name' => 'Auto-Submitted', 'value' => 'no']], 'lee@northwind.test', null],
]);

it('never marks mail the mailbox sent as bulk mail', function (): void {
    Http::fake([
        ...graphWellKnownFolderFakes([
            'sentitems' => ['id' => 'sent-folder-id', 'displayName' => 'Sent Items'],
        ]),
        'https://graph.microsoft.com/v1.0/me/messages/SENT1*' => Http::response(graphMessagePayload([
            'id' => 'SENT1',
            'parentFolderId' => 'sent-folder-id',
            'internetMessageHeaders' => [['name' => 'List-Unsubscribe', 'value' => '<https://example.com/u>']],
        ])),
    ]);

    $email = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->fetchMessage('SENT1');

    expect($email->isBulkMail)->toBeFalse();
});

it('does not treat a custom folder named Drafts as the well-known drafts folder', function (): void {
    Http::fake([
        ...graphWellKnownFolderFakes(),
        'https://graph.microsoft.com/v1.0/me/messages/CUSTOM1*' => Http::response(graphMessagePayload([
            'id' => 'CUSTOM1',
            'parentFolderId' => 'custom-drafts-id',
        ])),
    ]);

    $email = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->fetchMessage('CUSTOM1');

    expect($email->folder)->toBe(EmailFolder::Archive)
        ->and($email->direction)->toBe(EmailDirection::INBOUND);
});

it('maps a Graph sent message reconciliation property onto FetchedEmailData', function (): void {
    Http::fake([
        ...graphWellKnownFolderFakes(),
        'https://graph.microsoft.com/v1.0/me/messages/AAA1*' => Http::response([
            'id' => 'AAA1',
            'internetMessageId' => '<provider-id@example.com>',
            'conversationId' => 'conversation-1',
            'subject' => 'Hi',
            'bodyPreview' => 'Hi',
            'receivedDateTime' => '2026-01-15T10:00:00Z',
            'isRead' => true,
            'hasAttachments' => false,
            'parentFolderId' => 'sent-folder-id',
            'from' => ['emailAddress' => ['address' => 'owner@example.com', 'name' => 'Owner']],
            'toRecipients' => [['emailAddress' => ['address' => 'b@example.com', 'name' => 'B']]],
            'ccRecipients' => [],
            'bccRecipients' => [],
            'body' => ['contentType' => 'html', 'content' => '<p>Hi</p>'],
            'singleValueExtendedProperties' => [[
                'id' => 'String {00020329-0000-0000-c000-000000000046} Name RelaticleMessageId',
                'value' => '<local-id@example.com>',
            ]],
        ]),
    ]);

    $email = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->fetchMessage('AAA1');

    expect($email->providerMessageId)->toBe('AAA1')
        ->and($email->rfcMessageId)->toBe('<provider-id@example.com>')
        ->and($email->reconciliationMessageId)->toBe('<local-id@example.com>')
        ->and($email->threadId)->toBe('conversation-1')
        ->and($email->direction)->toBe(EmailDirection::OUTBOUND)
        ->and($email->folder)->toBe(EmailFolder::Sent);

    Http::assertSent(fn (Request $r): bool => str_contains((string) $r->url(), '/me/messages/AAA1')
        && str_contains(urldecode((string) $r->url()), 'singleValueExtendedProperties($filter=id eq \'String {00020329-0000-0000-C000-000000000046} Name RelaticleMessageId\')'));
});

it('marks mail the account sent as outbound when it sits in a custom folder', function (): void {
    $account = makeAzureAccount();

    Http::preventStrayRequests();
    Http::fake([
        ...graphWellKnownFolderFakes(),
        'https://graph.microsoft.com/v1.0/me/messages/MSG1*' => Http::response(graphMessagePayload([
            'parentFolderId' => 'clients-folder-id',
            'from' => ['emailAddress' => ['address' => Str::upper($account->email_address), 'name' => 'Me']],
        ])),
    ]);

    $fetched = resolve(MicrosoftGraphServiceFactory::class)->make($account)->fetchMessage('MSG1');

    expect($fetched->direction)->toBe(EmailDirection::OUTBOUND)
        ->and($fetched->folder)->toBe(EmailFolder::Archive);
});

it('keeps mail from someone else inbound when it sits in a custom folder', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        ...graphWellKnownFolderFakes(),
        'https://graph.microsoft.com/v1.0/me/messages/MSG1*' => Http::response(graphMessagePayload([
            'parentFolderId' => 'clients-folder-id',
        ])),
    ]);

    $fetched = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->fetchMessage('MSG1');

    expect($fetched->direction)->toBe(EmailDirection::INBOUND)
        ->and($fetched->folder)->toBe(EmailFolder::Archive);
});

it('maps a Graph message payload to FetchedEmailData', function (): void {
    Http::fake([
        ...graphWellKnownFolderFakes(),
        'https://graph.microsoft.com/v1.0/me/messages/AAA1*' => Http::response([
            'id' => 'AAA1',
            'internetMessageId' => '<rfc-abc@example.com>',
            'conversationId' => 'thread-1',
            'subject' => 'Hello',
            'bodyPreview' => 'Hi there',
            'receivedDateTime' => '2026-01-15T10:00:00Z',
            'isRead' => false,
            'hasAttachments' => false,
            'parentFolderId' => 'inbox-folder-id',
            'from' => ['emailAddress' => ['address' => 'sender@example.com', 'name' => 'Sender']],
            'toRecipients' => [['emailAddress' => ['address' => 'a@example.com', 'name' => 'Me']]],
            'ccRecipients' => [],
            'bccRecipients' => [],
            'body' => ['contentType' => 'html', 'content' => '<p>Hi</p>'],
        ]),
    ]);

    $service = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount());

    $email = $service->fetchMessage('AAA1');

    expect($email->providerMessageId)->toBe('AAA1')
        ->and($email->rfcMessageId)->toBe('<rfc-abc@example.com>')
        ->and($email->reconciliationMessageId)->toBeNull()
        ->and($email->threadId)->toBe('thread-1')
        ->and($email->subject)->toBe('Hello')
        ->and($email->bodyHtml)->toBe('<p>Hi</p>')
        ->and($email->direction)->toBe(EmailDirection::INBOUND)
        ->and($email->folder)->toBe(EmailFolder::Inbox)
        ->and($email->isRead)->toBeFalse();
});

it('replies through Graph /reply when in_reply_to matches a mailbox message', function (): void {
    Http::fake([
        'https://graph.microsoft.com/v1.0/me/messages/*/reply' => Http::response('', 202),
        'https://graph.microsoft.com/v1.0/me/messages*' => Http::response([
            'value' => [[
                'id' => 'ORIG1',
                'conversationId' => 'conv-1',
            ]],
        ]),
        'https://graph.microsoft.com/v1.0/me/sendMail' => Http::response('should not sendMail', 500),
    ]);

    $result = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->sendMessage([
        'subject' => 'Re: Hello',
        'body_html' => '<p>Reply</p>',
        'to' => [['email' => 'b@example.com', 'name' => 'B']],
        'in_reply_to' => '<orig@example.com>',
        'thread_id' => 'conv-1',
        'rfc_message_id' => '<reply@example.com>',
    ]);

    expect($result['thread_id'])->toBe('conv-1');

    Http::assertSent(fn (Request $r): bool => $r->method() === 'GET'
        && str_contains(urldecode((string) $r->url()), "internetMessageId eq '<orig@example.com>'"));

    Http::assertSent(function (Request $r): bool {
        $message = $r->data()['message'] ?? [];

        return $r->method() === 'POST'
            && str_contains((string) $r->url(), '/me/messages/ORIG1/reply')
            && ($message['body']['content'] ?? null) === '<p>Reply</p>'
            && $message['singleValueExtendedProperties'] === [[
                'id' => 'String {00020329-0000-0000-C000-000000000046} Name RelaticleMessageId',
                'value' => '<reply@example.com>',
            ]];
    });

    Http::assertNotSent(fn (Request $r): bool => str_contains((string) $r->url(), '/me/sendMail'));
});

it('sends the unsubscribe link of a message as its List-Unsubscribe property', function (): void {
    Http::fake(['https://graph.microsoft.com/v1.0/me/sendMail' => Http::response(null, 202)]);

    resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->sendMessage([
        'subject' => 'Offer', 'body_html' => '<p>Hi</p>', 'to' => [['email' => 'b@example.com', 'name' => 'B']],
        'rfc_message_id' => '<local-id@example.com>', 'unsubscribe_url' => 'https://relaticle.test/sequences/unsubscribe/token',
    ]);

    Http::assertSent(fn (Request $r): bool => $r->data()['message']['singleValueExtendedProperties'] === [
        ['id' => 'String {00020329-0000-0000-C000-000000000046} Name RelaticleMessageId', 'value' => '<local-id@example.com>'],
        ['id' => 'String 0x1045', 'value' => '<https://relaticle.test/sequences/unsubscribe/token>'],
    ]);
});

it('falls back to the conversation when the in-reply-to message is not in this mailbox', function (): void {
    Http::fake(function (Request $request) {
        if ($request->method() === 'GET') {
            if (str_contains(urldecode((string) $request->url()), 'internetMessageId')) {
                return Http::response(['value' => []]);
            }

            return Http::response([
                'value' => [[
                    'id' => 'LATEST1',
                    'conversationId' => 'conv-3',
                ]],
            ]);
        }

        if (str_contains((string) $request->url(), '/reply')) {
            return Http::response('', 202);
        }

        return Http::response('unexpected', 500);
    });

    $result = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->sendMessage([
        'subject' => 'Re: Hello',
        'body_html' => '<p>Reply</p>',
        'to' => [['email' => 'b@example.com', 'name' => 'B']],
        'in_reply_to' => '<missing@example.com>',
        'thread_id' => 'conv-3',
    ]);

    expect($result['thread_id'])->toBe('conv-3');

    Http::assertSent(fn (Request $r): bool => $r->method() === 'GET'
        && str_contains(urldecode((string) $r->url()), "internetMessageId eq '<missing@example.com>'"));
    Http::assertSent(fn (Request $r): bool => $r->method() === 'GET'
        && str_contains(urldecode((string) $r->url()), "conversationId eq 'conv-3'"));
    Http::assertSent(fn (Request $r): bool => $r->method() === 'POST'
        && str_contains((string) $r->url(), '/me/messages/LATEST1/reply'));
    Http::assertNotSent(fn (Request $r): bool => str_contains((string) $r->url(), '/me/sendMail'));
});

it('replies through the conversation when only thread_id is in this mailbox', function (): void {
    Http::fake([
        'https://graph.microsoft.com/v1.0/me/messages/*/reply' => Http::response('', 202),
        'https://graph.microsoft.com/v1.0/me/messages*' => Http::response([
            'value' => [[
                'id' => 'LATEST1',
                'conversationId' => 'conv-2',
            ]],
        ]),
        'https://graph.microsoft.com/v1.0/me/sendMail' => Http::response('should not sendMail', 500),
    ]);

    $result = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->sendMessage([
        'subject' => 'Re: Hello',
        'body_html' => '<p>Reply</p>',
        'to' => [['email' => 'b@example.com', 'name' => 'B']],
        'thread_id' => 'conv-2',
    ]);

    expect($result['thread_id'])->toBe('conv-2');

    Http::assertSent(fn (Request $r): bool => $r->method() === 'GET'
        && str_contains(urldecode((string) $r->url()), "conversationId eq 'conv-2'"));

    Http::assertSent(fn (Request $r): bool => $r->method() === 'POST'
        && str_contains((string) $r->url(), '/me/messages/LATEST1/reply'));
});

it('sends a new message when the in-reply-to original is not in this mailbox', function (): void {
    Http::fake([
        'https://graph.microsoft.com/v1.0/me/messages*' => Http::response(['value' => []]),
        'https://graph.microsoft.com/v1.0/me/sendMail' => Http::response('', 202),
    ]);

    $result = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->sendMessage([
        'subject' => 'Re: Hello',
        'body_html' => '<p>Reply from another mailbox</p>',
        'to' => [['email' => 'b@example.com', 'name' => 'B']],
        'in_reply_to' => '<orig@example.com>',
    ]);

    expect($result['thread_id'])->toStartWith('ms-pending-thread-');

    Http::assertSent(fn (Request $r): bool => str_contains((string) $r->url(), '/me/sendMail'));
    Http::assertNotSent(fn (Request $r): bool => str_contains((string) $r->url(), '/reply'));
});

it('does not treat a pending synthetic thread id as a Graph conversation', function (): void {
    Http::fake([
        'https://graph.microsoft.com/v1.0/me/sendMail' => Http::response('', 202),
        'https://graph.microsoft.com/v1.0/me/messages*' => Http::response('should not look up', 500),
    ]);

    resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->sendMessage([
        'subject' => 'Hi',
        'body_html' => '<p>Hi</p>',
        'to' => [['email' => 'b@example.com', 'name' => 'B']],
        'thread_id' => 'ms-pending-thread-01JABC',
    ]);

    Http::assertSent(fn (Request $r): bool => str_contains((string) $r->url(), '/me/sendMail'));
    Http::assertNotSent(fn (Request $r): bool => str_contains((string) $r->url(), '/me/messages'));
});

it('POSTs to /me/sendMail and returns provider ids', function (): void {
    Http::fake([
        'https://graph.microsoft.com/v1.0/me/sendMail' => Http::response('', 202),
    ]);

    $service = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount());

    $result = $service->sendMessage([
        'subject' => 'Hi',
        'body_html' => '<p>Hi</p>',
        'to' => [['email' => 'b@example.com', 'name' => 'B']],
        'rfc_message_id' => '<local-id@example.com>',
    ]);

    expect($result['provider_message_id'])->not->toBeEmpty();

    Http::assertSent(function (Request $r): bool {
        $message = $r->data()['message'];

        return str_contains((string) $r->url(), '/me/sendMail')
            && ! array_key_exists('internetMessageId', $message)
            && $message['singleValueExtendedProperties'] === [[
                'id' => 'String {00020329-0000-0000-C000-000000000046} Name RelaticleMessageId',
                'value' => '<local-id@example.com>',
            ]];
    });
});

it('finds a sent message by its reconciliation property', function (): void {
    Http::fake([
        'https://graph.microsoft.com/v1.0/me/messages*' => Http::response([
            'value' => [[
                'id' => 'AAA1',
                'conversationId' => 'thread-1',
                'internetMessageId' => '<provider-id@example.com>',
            ]],
        ]),
    ]);

    $result = resolve(MicrosoftGraphServiceFactory::class)
        ->make(makeAzureAccount())
        ->findSentMessage('<local-id@example.com>', 'recipient@example.com', now());

    expect($result)->toBe([
        'provider_message_id' => 'AAA1',
        'thread_id' => 'thread-1',
        'rfc_message_id' => '<provider-id@example.com>',
    ]);

    Http::assertSent(fn (Request $r): bool => str_contains(urldecode((string) $r->url()), "singleValueExtendedProperties/Any(ep: ep/id eq 'String {00020329-0000-0000-C000-000000000046} Name RelaticleMessageId' and ep/value eq '<local-id@example.com>')"));
});

it('includes file attachments in the /me/sendMail payload', function (): void {
    Http::fake([
        'https://graph.microsoft.com/v1.0/me/sendMail' => Http::response('', 202),
    ]);

    $service = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount());

    $service->sendMessage([
        'subject' => 'Hi',
        'body_html' => '<p>Hi</p>',
        'to' => [['email' => 'b@example.com', 'name' => 'B']],
        'attachments' => [[
            'filename' => 'report.pdf',
            'mime_type' => 'application/pdf',
            'content' => 'PDF-BYTES',
        ]],
    ]);

    Http::assertSent(function (Request $r): bool {
        $attachments = $r->data()['message']['attachments'] ?? [];

        return $attachments !== []
            && $attachments[0]['@odata.type'] === '#microsoft.graph.fileAttachment'
            && $attachments[0]['name'] === 'report.pdf'
            && $attachments[0]['contentType'] === 'application/pdf'
            && $attachments[0]['contentBytes'] === base64_encode('PDF-BYTES');
    });
});

it('marks cid images as inline file attachments on sendMail', function (): void {
    Http::fake([
        'https://graph.microsoft.com/v1.0/me/sendMail' => Http::response('', 202),
    ]);

    $service = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount());

    $service->sendMessage([
        'subject' => 'Hi',
        'body_html' => '<p><img src="cid:logo@example.test"></p>',
        'to' => [['email' => 'b@example.com', 'name' => 'B']],
        'attachments' => [[
            'filename' => 'logo.png',
            'mime_type' => 'image/png',
            'content' => 'PNG-BYTES',
            'is_inline' => true,
            'content_id' => 'logo@example.test',
        ]],
    ]);

    Http::assertSent(function (Request $r): bool {
        $attachments = $r->data()['message']['attachments'] ?? [];

        return $attachments !== []
            && $attachments[0]['isInline'] === true
            && $attachments[0]['contentId'] === 'logo@example.test'
            && $attachments[0]['name'] === 'logo.png'
            && $attachments[0]['contentBytes'] === base64_encode('PNG-BYTES');
    });
});

it('expands and maps inbound attachment metadata into FetchedEmailData', function (): void {
    Http::fake([
        ...graphWellKnownFolderFakes(),
        'https://graph.microsoft.com/v1.0/me/messages/AAA2*' => Http::response([
            'id' => 'AAA2',
            'internetMessageId' => '<rfc-att@example.com>',
            'conversationId' => 'thread-2',
            'subject' => 'With file',
            'bodyPreview' => 'see attached',
            'receivedDateTime' => '2026-01-15T10:00:00Z',
            'isRead' => true,
            'hasAttachments' => true,
            'parentFolderId' => 'inbox-folder-id',
            'from' => ['emailAddress' => ['address' => 'sender@example.com', 'name' => 'Sender']],
            'toRecipients' => [['emailAddress' => ['address' => 'a@example.com', 'name' => 'Me']]],
            'ccRecipients' => [],
            'bccRecipients' => [],
            'body' => ['contentType' => 'html', 'content' => '<p>Hi</p>'],
            'attachments' => [[
                '@odata.type' => '#microsoft.graph.fileAttachment',
                'id' => 'att-1',
                'name' => 'report.pdf',
                'contentType' => 'application/pdf',
                'size' => 2048,
                'isInline' => false,
                'contentId' => null,
            ]],
        ]),
    ]);

    $email = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->fetchMessage('AAA2');

    expect($email->hasAttachments)->toBeTrue()
        ->and($email->attachments)->toHaveCount(1)
        ->and($email->attachments[0]['filename'])->toBe('report.pdf')
        ->and($email->attachments[0]['mime_type'])->toBe('application/pdf')
        ->and($email->attachments[0]['size'])->toBe(2048)
        ->and($email->attachments[0]['attachment_id'])->toBe('att-1')
        ->and($email->attachments[0]['inline_data'])->toBeNull()
        ->and($email->attachments[0]['is_inline'] ?? null)->toBeFalse();

    Http::assertSent(fn (Request $r): bool => str_contains((string) $r->url(), '/me/messages/AAA2')
        && str_contains(urldecode((string) $r->url()), '$expand=attachments'));
});

it('selects the inline content id through the fileAttachment type Graph accepts', function (): void {
    Http::fake([
        ...graphWellKnownFolderFakes(),
        'https://graph.microsoft.com/v1.0/me/messages/AAA2*' => Http::response(['id' => 'AAA2']),
    ]);

    resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->fetchMessage('AAA2');

    Http::assertSent(fn (Request $r): bool => str_contains((string) $r->url(), '/me/messages/AAA2')
        && str_contains(urldecode((string) $r->url()), 'isInline,microsoft.graph.fileAttachment/contentId)'));
});

it('stores Graph inline cid images so the reader can rewrite them', function (): void {
    Http::fake([
        ...graphWellKnownFolderFakes(),
        'https://graph.microsoft.com/v1.0/me/messages/AAA3*' => Http::response(graphMessagePayload([
            'id' => 'AAA3',
            'internetMessageId' => '<rfc-cid@example.com>',
            'conversationId' => 'thread-3',
            'subject' => 'With logo',
            'bodyPreview' => 'see logo',
            'hasAttachments' => false,
            'body' => ['contentType' => 'html', 'content' => '<p><img src="cid:logo@example.test"></p>'],
            'attachments' => [[
                '@odata.type' => '#microsoft.graph.fileAttachment',
                'id' => 'att-inline-1',
                'name' => 'logo.png',
                'contentType' => 'image/png',
                'size' => 1024,
                'isInline' => true,
                'contentId' => 'logo@example.test',
            ]],
        ])),
    ]);

    $account = makeAzureAccount();
    $fetched = resolve(MicrosoftGraphServiceFactory::class)->make($account)->fetchMessage('AAA3');

    expect($fetched->attachments[0]['is_inline'] ?? null)->toBeTrue();

    $email = resolve(StoreEmailAction::class)->execute($account, $fetched)->load(['body', 'attachments']);
    $attachment = $email->attachments()->sole();

    expect($attachment->is_inline)->toBeTrue()
        ->and($attachment->content_id)->toBe('logo@example.test')
        ->and($email->downloadAttachments())->toHaveCount(0);

    $html = $email->sanitizedBodyHtml();

    expect($html)
        ->toContain(route('email-attachments.inline', $attachment->getKey()))
        ->not->toContain('cid:logo@example.test');
});

it('keeps angle brackets in the plain-text body preview', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        ...graphWellKnownFolderFakes(),
        'https://graph.microsoft.com/v1.0/me/messages/MSG1*' => Http::response(graphMessagePayload([
            'bodyPreview' => 'Jane <jane@example.com> wrote: a<b &amp; ready',
        ])),
    ]);

    $fetched = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->fetchMessage('MSG1');

    expect($fetched->snippet)->toBe('Jane <jane@example.com> wrote: a<b &amp; ready');
});

it('fetches a stored rest id after a folder move by translating it to an immutable id', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        ...graphWellKnownFolderFakes(),
        'https://graph.microsoft.com/v1.0/me/messages/OLDREST*' => Http::response(['error' => ['code' => 'ErrorItemNotFound']], 404),
        'https://graph.microsoft.com/v1.0/me/translateExchangeIds' => Http::response([
            'value' => [[
                'sourceId' => 'OLDREST',
                'targetId' => 'IMMUTABLE1',
                'targetIdType' => 'restImmutableEntryId',
            ]],
        ]),
        'https://graph.microsoft.com/v1.0/me/messages/IMMUTABLE1*' => Http::response(graphMessagePayload([
            'id' => 'IMMUTABLE1',
            'parentFolderId' => 'inbox-folder-id',
        ])),
    ]);

    $fetched = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->fetchMessage('OLDREST');

    expect($fetched->providerMessageId)->toBe('IMMUTABLE1');

    Http::assertSent(fn (Request $r): bool => $r->method() === 'POST'
        && str_contains((string) $r->url(), '/me/translateExchangeIds')
        && $r['sourceIdType'] === 'restId'
        && $r['targetIdType'] === 'restImmutableEntryId');
    Http::assertSent(fn (Request $r): bool => $r->method() === 'GET'
        && str_contains((string) $r->url(), '/me/messages/IMMUTABLE1'));
});

it('downloads an attachment after a folder move by translating a stored rest id', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        'https://graph.microsoft.com/v1.0/me/messages/OLDREST*' => Http::response(['error' => ['code' => 'ErrorItemNotFound']], 404),
        'https://graph.microsoft.com/v1.0/me/translateExchangeIds' => Http::response([
            'value' => [[
                'sourceId' => 'OLDREST',
                'targetId' => 'IMMUTABLE1',
                'targetIdType' => 'restImmutableEntryId',
            ]],
        ]),
        'https://graph.microsoft.com/v1.0/me/messages/IMMUTABLE1*' => Http::response([
            'id' => 'att-1',
            'contentBytes' => base64_encode('file-bytes'),
        ]),
    ]);

    $bytes = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->downloadAttachment('OLDREST', 'att-1');

    expect($bytes)->toBe('file-bytes');

    Http::assertSent(fn (Request $r): bool => $r->method() === 'GET'
        && str_contains((string) $r->url(), '/me/messages/IMMUTABLE1/attachments/att-1'));
});

it('reads the delivery status of a Microsoft report from its MIME content', function (string $mime, int $status, ?array $recipients): void {
    Http::fake([
        ...graphWellKnownFolderFakes(),
        'https://graph.microsoft.com/v1.0/me/messages/DSN1/$value*' => Http::response($mime, $status),
        'https://graph.microsoft.com/v1.0/me/messages/DSN1*' => Http::response(graphMessagePayload([
            'id' => 'DSN1',
            'internetMessageHeaders' => [['name' => 'Content-Type', 'value' => 'multipart/report; report-type=delivery-status']],
            'from' => ['emailAddress' => ['address' => 'postmaster@outlook.com', 'name' => null]],
        ])),
    ]);

    $email = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->fetchMessage('DSN1');

    expect($email->automatic)->toBe('report')->and($email->report?->recipients)->toBe($recipients);
})->with([
    'a permanent failure' => [
        "Content-Type: multipart/report; report-type=delivery-status; boundary=\"b1\"\r\n\r\n--b1\r\nContent-Type: text/plain\r\n\r\nYour message was not delivered.\r\n--b1\r\nContent-Type: message/delivery-status\r\n\r\nReporting-MTA: dns;AM0PR01MB1234.eurprd01.prod.exchangelabs.com\r\n\r\nFinal-Recipient: rfc822;Lee@Northwind.test\r\nAction: failed\r\nStatus: 5.1.10\r\nDiagnostic-Code: smtp;550 5.1.10 RESOLVER.ADR.RecipientNotFound\r\n\r\n--b1\r\nContent-Type: message/rfc822\r\n\r\nSubject: Your renewal offer\r\n\r\n--b1--\r\n",
        200, [['recipient' => 'lee@northwind.test', 'action' => 'failed', 'status' => '5.1.10']],
    ],
    'a delay, base64 encoded' => [
        "Content-Type: multipart/report; boundary=\"b1\"\r\n\r\n--b1\r\nContent-Type: message/delivery-status\r\nContent-Transfer-Encoding: base64\r\n\r\n".base64_encode("Reporting-MTA: dns;mail.example\r\n\r\nFinal-Recipient: rfc822;lee@northwind.test\r\nAction: delayed\r\nStatus: 4.4.7\r\n")."\r\n--b1--\r\n",
        200, [['recipient' => 'lee@northwind.test', 'action' => 'delayed', 'status' => '4.4.7']],
    ],
    'content without a status part' => ["Content-Type: text/plain\r\n\r\nYour message was not delivered.\r\n", 200, null],
    'content Graph does not return' => ['', 404, null],
    'a content request Graph throttles' => ['', 429, null],
    'a content request Graph fails' => ['', 503, null],
]);

it('keeps a Microsoft report unclassified when the request for its MIME content times out', function (): void {
    Http::fake([
        ...graphWellKnownFolderFakes(),
        'https://graph.microsoft.com/v1.0/me/messages/DSN1/$value*' => Http::failedConnection(),
        'https://graph.microsoft.com/v1.0/me/messages/DSN1*' => Http::response(graphMessagePayload([
            'id' => 'DSN1',
            'internetMessageHeaders' => [['name' => 'Content-Type', 'value' => 'multipart/report; report-type=delivery-status']],
            'from' => ['emailAddress' => ['address' => 'postmaster@outlook.com', 'name' => null]],
        ])),
    ]);

    $email = resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->fetchMessage('DSN1');

    expect([$email->automatic, $email->report])->toBe(['report', null]);
});

it('asks for no MIME content when the message is not a delivery report', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        ...graphWellKnownFolderFakes(),
        'https://graph.microsoft.com/v1.0/me/messages/MSG1?*' => Http::response(graphMessagePayload()),
    ]);

    expect(resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->fetchMessage('MSG1')->report)->toBeNull();
    Http::assertNotSent(fn (Request $r): bool => str_contains((string) $r->url(), '$value'));
});

it('reports a moved message as unresolved when Graph translates its id to nothing', function (): void {
    Http::preventStrayRequests();
    Http::fake([
        ...graphWellKnownFolderFakes(),
        'https://graph.microsoft.com/v1.0/me/messages/OLDREST*' => Http::response(['error' => ['code' => 'ErrorItemNotFound']], 404),
        'https://graph.microsoft.com/v1.0/me/translateExchangeIds' => Http::response(['value' => []]),
    ]);

    expect(fn () => resolve(MicrosoftGraphServiceFactory::class)->make(makeAzureAccount())->fetchMessage('OLDREST'))
        ->toThrow(MailMessageUnresolved::class);
});
