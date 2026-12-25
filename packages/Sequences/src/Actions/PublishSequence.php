<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Number;
use Illuminate\Validation\ValidationException;
use Relaticle\EmailIntegration\Services\ForwardAttachmentCopyService;
use Relaticle\Sequences\Data\Definition;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Data\StepFiles;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceVersion;
use Relaticle\Sequences\Queries\StepFilesQuery;

final readonly class PublishSequence
{
    public function __construct(private LockSequence $lock, private StepFilesQuery $files, private ForwardAttachmentCopyService $limits) {}

    public function execute(User $user, Sequence $sequence, int $expectedRevision): SequenceVersion
    {
        return DB::transaction(function () use ($user, $sequence, $expectedRevision): SequenceVersion {
            $current = $this->lock->execute($user, $sequence, $expectedRevision);
            throw_if($current->archived_at !== null, ValidationException::withMessages(['sequence_id' => __('sequences::library.archived')]));
            $definition = Definition::checked($current->draft->toArray(), $user->currentWorkspace, publishing: true, author: $user);
            $this->assertFilesFit($user, $definition);
            $previous = $current->publishedVersion;

            if ($previous && ! $current->hasUnpublishedChanges()) {
                return $previous;
            }

            $version = SequenceVersion::query()->create([
                'workspace_id' => $current->workspace_id,
                'sequence_id' => $current->getKey(),
                'publisher_id' => $user->getKey(),
                'ordinal' => ($previous->ordinal ?? 0) + 1,
                'definition' => $definition,
            ]);

            $current->update(['published_version_id' => $version->getKey(), 'revision' => $expectedRevision + 1]);

            return $version;
        });
    }

    private function assertFilesFit(User $user, Definition $definition): void
    {
        $steps = array_filter($definition->steps, static fn (Step $step): bool => $step->kind === 'email' && ($step->attachments !== [] || StepFiles::images($step->body) !== []));
        $providers = array_any($steps, static fn (Step $step): bool => $step->isUnattended()) ? $this->files->providers($user->currentWorkspace->id) : [];
        foreach ($steps as $index => $step) {
            $refuse = static fn (string $problem, array $limits = []): ValidationException => ValidationException::withMessages([
                "steps.$index.attachments" => __("sequences::mail.files_$problem", ['position' => $index + 1, ...$limits]),
            ]);
            throw_if($this->files->gone($user, $step->attachments, $step->body), $refuse(StepFilesQuery::GONE));
            // A person sends a reminder from their own mail app, which has its own limits.
            foreach ($step->isUnattended() ? $providers : [] as $provider) {
                throw_if($this->files->problem($user, $provider, $step->attachments, $step->body) !== null, $refuse(StepFilesQuery::TOO_LARGE, [
                    'provider' => $provider->getLabel(), 'max' => Number::fileSize($this->limits->maxFileBytes($provider)), 'total' => Number::fileSize($this->limits->maxTotalBytes($provider, strlen($step->body))),
                ]));
            }
        }
    }
}
