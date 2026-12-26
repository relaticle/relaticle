<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Livewire\Concerns;

use Filament\Notifications\Notification;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;
use Throwable;

trait NotifiesRefusals
{
    public function exceptionNotifiesRefusals(Throwable $e): void
    {
        if ($e instanceof ValidationException) {
            $this->notifyRefusal(Arr::flatten(Arr::except($e->errors(), $this->inlineErrors())));
        }
    }

    protected function refuse(string $key, string $message): void
    {
        $this->addError($key, $message);
        $this->notifyRefusal([$message]);
    }

    /** @return list<string> */
    protected function inlineErrors(): array
    {
        return [];
    }

    /** @param array<array-key, string> $messages */
    private function notifyRefusal(array $messages): void
    {
        $messages = array_map(e(...), array_values(array_unique($messages)));
        if ($messages === []) {
            return;
        }

        $notification = Notification::make()->danger()->title(array_shift($messages));
        if ($messages !== []) {
            $notification->body(implode('<br>', $messages))->persistent();
        }
        $notification->send();
    }
}
