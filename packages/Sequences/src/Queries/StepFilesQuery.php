<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Queries;

use App\Models\User;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Relaticle\EmailIntegration\Enums\EmailProvider;
use Relaticle\EmailIntegration\Models\ConnectedAccount;
use Relaticle\EmailIntegration\Models\EmailAttachment;
use Relaticle\EmailIntegration\Services\ForwardAttachmentCopyService;
use Relaticle\EmailIntegration\Support\ComposerInlineImage;
use Relaticle\Sequences\Data\Definition;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Data\StepFiles;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceVersion;

final readonly class StepFilesQuery
{
    public const string GONE = 'gone';

    public const string TOO_LARGE = 'too_large';

    public function __construct(private ComposerInlineImage $images, private ForwardAttachmentCopyService $limits) {}

    // A sequence has no mailbox of its own when it is published, so its files fit every kind that sends in the workspace.
    /** @return list<EmailProvider> */
    public function providers(string $workspaceId): array
    {
        /** @var Collection<int, ConnectedAccount> $mailboxes */
        $mailboxes = ConnectedAccount::query()->where('workspace_id', $workspaceId)->connected()->get();

        $sending = array_filter($mailboxes->all(), static fn (ConnectedAccount $mailbox): bool => $mailbox->hasSend());
        $providers = array_map(static fn (ConnectedAccount $mailbox): EmailProvider => $mailbox->provider, $sending);

        return $providers === [] ? [EmailProvider::GMAIL] : array_values(array_unique($providers, SORT_REGULAR));
    }

    /** @return array{path: string, name: string}|null the file a link names, for somebody who may see the sequence or run that holds it */
    public function find(User $user, string $holder, string $id, string $key): ?array
    {
        foreach ($holder === StepFiles::RUN ? $this->ofRun($user, $id) : $this->ofSequence($user, $id) as ['attachments' => $files, 'body' => $body]) {
            $images = array_map(static fn (string $path): array => ['path' => $path, 'name' => 'image.'.pathinfo($path, PATHINFO_EXTENSION)], StepFiles::images($body));
            $found = array_find([...$files, ...$images], static fn (array $file): bool => StepFiles::key($file['path']) === $key);
            if ($found !== null) {
                return $found;
            }
        }

        return null;
    }

    /** @return iterable<int, array{attachments: list<array{path: string, name: string}>, body: string}> */
    private function ofSequence(User $user, string $id): iterable
    {
        $sequence = Sequence::query()->find($id);
        if (! $sequence instanceof Sequence || $user->cannot('view', $sequence)) {
            return;
        }
        yield from $this->contents($sequence->draft);
        foreach (SequenceVersion::query()->where('sequence_id', $sequence->id)->latest('ordinal')->lazy(20) as $version) {
            yield from $this->contents($version->definition);
        }
    }

    // A message that is already prepared keeps the files it was prepared with.
    /** @return iterable<int, array{attachments: list<array{path: string, name: string}>, body: string}> */
    private function ofRun(User $user, string $id): iterable
    {
        $row = $user->can('viewAny', Sequence::class) ? Enrollment::query()->visibleTo($user)->with('run')->find($id) : null;
        if (! $row instanceof Enrollment) {
            return;
        }
        foreach ($row->prepared ?? [] as $stored) {
            yield ['attachments' => $stored['attachments'] ?? [], 'body' => (string) ($stored['body'] ?? '')];
        }
        yield from $this->contents($row->definition());
    }

    /** @return list<array{attachments: list<array{path: string, name: string}>, body: string}> */
    private function contents(Definition $definition): array
    {
        return array_map(static fn (Step $step): array => ['attachments' => $step->attachments, 'body' => $step->body], $definition->steps);
    }

    /** @param  list<array{path: string, name: string, size: int}>  $attachments */
    public function gone(User $user, array $attachments, string $body): bool
    {
        $disk = Storage::disk(EmailAttachment::disk());

        return array_any(array_column($attachments, 'path'), fn (string $path): bool => $this->images->authorizedPath($user, $path) === null || ! $disk->exists($path))
            || array_any(StepFiles::images($body), fn (string $path): bool => $this->images->readablePath($user, $path) === null);
    }

    /**
     * @param  list<array{path: string, name: string, size: int}>  $attachments
     * @return self::GONE|self::TOO_LARGE|null why a mailbox of this kind cannot send the files and images
     */
    public function problem(User $user, EmailProvider $provider, array $attachments, string $body): ?string
    {
        if ($this->gone($user, $attachments, $body)) {
            return self::GONE;
        }
        try {
            $this->limits->assertFitsProvider($provider, array_map(Storage::disk(EmailAttachment::disk())->size(...), [...array_column($attachments, 'path'), ...StepFiles::images($body)]), strlen($body));
        } catch (ValidationException) {
            return self::TOO_LARGE;
        }

        return null;
    }
}
