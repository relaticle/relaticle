<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Livewire;

use Filament\Notifications\Notification;
use Filament\Support\Facades\FilamentTimezone;
use Illuminate\Contracts\View\View;
use Livewire\Component;
use Relaticle\CustomAttributes\Services\RecordValues;

final class ValueMenu extends Component
{
    /** @var list<array{source: string, actor: string, avatar: string|null, at: string, value: string|null}> */
    public array $entries = [];

    private RecordValues $values;

    public function boot(RecordValues $values): void
    {
        $this->values = $values;
    }

    public function loadHistory(string $record, string $attribute): void
    {
        $this->entries = $this->values->history($record, $attribute, FilamentTimezone::get());
    }

    public function paste(string $record, string $attribute, string $value): bool
    {
        return $this->tell($this->values->write($record, $attribute, $value));
    }

    public function clear(string $record, string $attribute): bool
    {
        return $this->tell($this->values->write($record, $attribute, null));
    }

    /** @param list<string> $records */
    public function act(string $action, array $records, string $attribute): bool
    {
        $started = $this->values->act($action, $records, $attribute);

        if ($started === null) {
            return $this->tell($this->values->forbidden());
        }

        if ($started !== []) {
            $this->dispatch('value-action-started', attribute: $attribute, records: $started);
        }

        return $started !== [];
    }

    public function render(): View
    {
        return view('custom-attributes::livewire.value-menu');
    }

    private function tell(?string $refusal): bool
    {
        if ($refusal === null) {
            return true;
        }

        Notification::make()->danger()->title(__('custom-attributes::custom-attributes.value_menu.not_saved'))->body($refusal)->send();

        return false;
    }
}
