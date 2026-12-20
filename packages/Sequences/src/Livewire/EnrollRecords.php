<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Livewire;

use App\Enums\CrmEntity;
use App\Models\Task;
use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;
use Livewire\Attributes\Locked;
use Livewire\Attributes\On;
use Livewire\Component;
use Relaticle\Sequences\Data\EnrollmentInput;
use Relaticle\Sequences\Data\EnrollmentPreview;
use Relaticle\Sequences\Models\Sequence;
use Relaticle\Sequences\Models\SequenceVersion;
use Relaticle\Sequences\Queries\EnrollmentPreviewQuery;

final class EnrollRecords extends Component
{
    #[Locked]
    public bool $opened = false;

    #[Locked]
    public ?string $versionId = null;

    #[Locked]
    public ?string $selected = null;

    /** @var array<string, string> */
    #[Locked]
    public array $sources = [];

    /** @var array<string, array<string, mixed>> */
    public array $rows = [];

    public string $search = '';

    /** @param array<string, string> $sources */
    #[On('preview-sequence')]
    public function open(array $sources = [], ?string $versionId = null): void
    {
        $this->reset();
        $this->user();
        foreach ($sources as $id => $type) {
            $this->add($type, $id);
        }
        $this->selected = array_key_first($sources);
        $this->opened = true;
        $this->versionId = $versionId ?? $this->sequences()->first()?->published_version_id;
        $this->dispatch('show-enrollment');
    }

    public function chooseVersion(string $id): void
    {
        $this->versionId = $id;
        $this->rows = [];
    }

    public function add(string $type, string $id): void
    {
        abort_unless(CrmEntity::tryFrom($type) && Str::isUlid($id), 422);
        $this->sources[$id] = $type;
        $this->selected = $id;
        $this->search = '';
    }

    public function remove(string $id): void
    {
        unset($this->sources[$id], $this->rows[$id]);
        if ($this->selected === $id) {
            $this->selected = array_key_first($this->sources);
        }
    }

    public function select(string $id): void
    {
        abort_unless(isset($this->sources[$id]), 422);
        $this->selected = $id;
    }

    public function follow(string $id, string $target): void
    {
        $this->select($id);
        $this->rows[$id]['target'] = $target;
        unset($this->rows[$id]['recipientId'], $this->rows[$id]['address']);
    }

    public function recipient(string $id, string $person): void
    {
        $this->select($id);
        $this->rows[$id]['recipientId'] = $person;
        unset($this->rows[$id]['address']);
    }

    public function render(): View
    {
        if (! $this->opened) {
            return view('sequences::livewire.enroll-records');
        }

        $user = $this->user();
        $version = SequenceVersion::query()->find($this->versionId);
        $previews = $version ? $this->previews($user, $version) : [];
        $active = $previews[$this->selected] ?? null;

        return view('sequences::livewire.enroll-records', [
            'version' => $version,
            'sequences' => $this->sequences(),
            'members' => User::query()->memberOf($user->currentWorkspace)->orderBy('name')->get()->keyBy('id'),
            'matches' => resolve(EnrollmentPreviewQuery::class)->search($user, $this->search, array_keys($this->sources)),
            'previews' => $previews,
            'active' => $active,
            'counts' => collect($previews)->countBy(static fn (EnrollmentPreview $preview): string => $preview->disposition()),
        ]);
    }

    /** @return array<string, EnrollmentPreview> */
    private function previews(User $user, SequenceVersion $version): array
    {
        $inputs = [];
        foreach ($this->sources as $id => $type) {
            $inputs[$id] = EnrollmentInput::checked(CrmEntity::from($type), $id, $this->rows[$id] ?? []);
        }

        $previews = resolve(EnrollmentPreviewQuery::class)->previewMany($user, $version, $inputs);
        $defaults = [];
        foreach ($version->definition->steps as $step) {
            $defaults[$step->id] = Arr::only($step->toArray(), ['gap', 'unit', 'title', 'notes']);
        }

        foreach ($previews as $id => $preview) {
            $target = $preview->target;
            $this->rows[$id]['target'] ??= $target ? $target->getMorphClass().':'.$target->getKey() : '';
            $this->rows[$id]['ownerId'] ??= $user->id;
            $this->rows[$id]['address'] ??= '';
            if ($id === $this->selected) {
                $this->rows[$id]['overrides'] = array_replace_recursive($defaults, $inputs[$id]->overrides);

                continue;
            }

            foreach ($this->rows[$id]['overrides'] ?? [] as $stepId => $changes) {
                if (! is_array($changes) || ! isset($defaults[$stepId])) {
                    continue;
                }
                foreach ($defaults[$stepId] as $field => $default) {
                    $value = $changes[$field] ?? null;
                    if ($value === $default || ($field === 'gap' && $value === (string) $default)) {
                        unset($this->rows[$id]['overrides'][$stepId][$field]);
                    }
                }
                if ($this->rows[$id]['overrides'][$stepId] === []) {
                    unset($this->rows[$id]['overrides'][$stepId]);
                }
            }
            if (($this->rows[$id]['overrides'] ?? null) === []) {
                unset($this->rows[$id]['overrides']);
            }
        }

        return $previews;
    }

    /** @return Collection<int, Sequence> */
    private function sequences(): Collection
    {
        return Sequence::query()->whereNotNull('published_version_id')->with('publishedVersion:id,ordinal')
            ->orderByDesc('enabled')->orderBy('name')->get(['id', 'name', 'published_version_id', 'enabled']);
    }

    private function user(): User
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User && $user->isCurrentWorkspace(Filament::getTenant())
            && $user->can('viewAny', Sequence::class) && $user->can('create', Task::class), 403);

        return $user;
    }
}
