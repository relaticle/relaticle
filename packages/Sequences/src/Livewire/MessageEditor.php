<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Livewire;

use App\Models\User;
use Filament\Facades\Filament;
use Illuminate\Contracts\View\View;
use Livewire\Attributes\Locked;
use Livewire\Component;
use Relaticle\Sequences\Actions\EditMessage;
use Relaticle\Sequences\Data\PreparedStep;
use Relaticle\Sequences\Data\StepFiles;
use Relaticle\Sequences\Models\Enrollment;
use Relaticle\Sequences\Models\SequenceMessage;

final class MessageEditor extends Component
{
    #[Locked]
    public string $enrollmentId;

    #[Locked]
    public string $messageId;

    #[Locked]
    public string $stepId;

    #[Locked]
    public string $revision;

    /** @var array<string, array{subject: string, body: string}> the email under the id of its step, as the text field of the sequence editor reads it */
    public array $steps = [];

    /** @var array<string, string> where the browser finds each image of the text */
    #[Locked]
    public array $images = [];

    public function mount(string $enrollmentId, string $messageId): void
    {
        $this->enrollmentId = $enrollmentId;
        $this->messageId = $messageId;
        $message = $this->message();
        $prepared = $this->prepared($message);
        $this->stepId = $message->step_id;
        $this->revision = $message->revision;
        $this->steps = [$message->step_id => ['subject' => $prepared->subject, 'body' => StepFiles::keyed($prepared->text())]];
        foreach (StepFiles::images($prepared->text()) as $path) {
            $this->images[StepFiles::key($path)] = StepFiles::ofRun($enrollmentId)->url($path);
        }
    }

    public function save(EditMessage $edit): void
    {
        $this->resetValidation();
        ['subject' => $subject, 'body' => $body] = $this->steps[$this->stepId];
        $edit->execute($this->user(), $this->message(), $this->revision, $subject, $body);
        $this->dispatch('step-updated', enrollment: $this->enrollmentId);
    }

    public function render(): View
    {
        $prepared = $this->prepared($this->message());

        return view('sequences::livewire.message-editor', [
            'prepared' => $prepared,
            'links' => StepFiles::ofRun($this->enrollmentId),
        ]);
    }

    private function prepared(SequenceMessage $message): PreparedStep
    {
        return PreparedStep::fromArray($message->step_id, $this->row()->prepared[$message->step_id]);
    }

    private function message(): SequenceMessage
    {
        return SequenceMessage::query()->where('run_id', $this->row()->run_id)->findOrFail($this->messageId);
    }

    private function row(): Enrollment
    {
        $user = $this->user();
        $row = Enrollment::query()->visibleTo($user)->findOrFail($this->enrollmentId);
        abort_unless($row->decidedBy($user), 403);

        return $row;
    }

    private function user(): User
    {
        $user = Filament::auth()->user();
        abort_unless($user instanceof User && $user->isCurrentWorkspace(Filament::getTenant()), 403);

        return $user;
    }
}
