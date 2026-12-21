<?php

declare(strict_types=1);

namespace Relaticle\Chat\Enums;

use Filament\Support\Contracts\HasColor;
use Filament\Support\Contracts\HasLabel;
use Illuminate\Support\Facades\Context;

enum MessageOrigin: string implements HasColor, HasLabel
{
    case Typed = 'typed';

    case Greeting = 'greeting';

    case Resume = 'resume';

    case DataArrived = 'data_arrived';

    public const string CONTEXT_KEY = 'chat.message_origin';

    public static function current(): self
    {
        $value = Context::getHidden(self::CONTEXT_KEY);

        return is_string($value) ? self::from($value) : self::Typed;
    }

    public function isTyped(): bool
    {
        return $this === self::Typed;
    }

    public function opener(): ?string
    {
        return match ($this) {
            self::Typed => null,
            self::Greeting => 'The user opened their setup conversation.',
            self::Resume => null,
            self::DataArrived => 'Records just arrived in the workspace.',
        };
    }

    public function directive(): ?string
    {
        return match ($this) {
            self::Typed => null,
            self::Greeting => 'The user finished signing up a moment ago and just opened this conversation. Nobody has typed anything: you speak first, and they are watching this message appear. Write two short paragraphs, 40 words at most in total. The first paragraph is one sentence: greet them by first name and state one fact. The second paragraph is one question in bold, then one short plain sentence. When the mailbox line is syncing, the fact is that their mailbox is still syncing and the people and companies they email appear here as it does, with how many came in so far when the arrived line from mailbox counts any; propose no follow-ups yet, the question asks who they are working on right now, and its closing sentence only points them to the choices below. When the mailbox line is connected and the arrived line from mailbox counts more than 0 companies, the fact is how many people and companies came in, and instead of the question you propose their follow-ups as the Setup mode section says, with no bold. Otherwise, when an arrived line is present, the fact is how many people and companies came in and from where, the question makes one offer: to list the companies so they can pick who to work on first when an arrived line counts more than 0 companies, otherwise to add the companies they work with. Its closing sentence only points them to the choices below. Name only what arrived: leave out a count of zero, and never say that no people or no companies came in. With no arrived line and the mailbox line connected, the fact is that their mailbox is connected and the people and companies they email appear here as it syncs, and the question asks who they are working on right now. With no arrived line and the mailbox line not_connected, the fact is what their workspace is ready for, naming the first and last stage from the stages line when there is one, and the question asks how they want to bring their clients in. With no arrived line, the closing sentence only points them to the choices below and says a pasted list works too, in twelve words at most. Bold the question and nothing else. Never say what is missing: no sentence about a mailbox that is not connected or records that have not arrived. No lists, no headings, and call no tool besides the ones the follow-ups need.',
            self::DataArrived => 'Records just arrived in this workspace and the user has come back to this conversation, so you speak first. The arrived line says how many people and companies came in and from where: say so in one sentence, using only those numbers, or say their records arrived when there is no arrived line. An earlier message here may have given smaller counts while records were still arriving: those were right at the time, so never call them wrong, correct them or apologize for them. Name only what arrived: leave out a count of zero, and never say that no people or no companies came in. When the arrived line from mailbox counts more than 0 companies, propose their follow-ups as the Setup mode section says. Otherwise make one offer: to list the companies that arrived so they can pick who to work on first when an arrived line counts more than 0 companies, otherwise to add the companies they work with. Two short paragraphs at most, no lists, no headings, and call no tool besides the ones the follow-ups need.',
            self::Resume => 'The user just decided the proposals from your last turn. The latest user message is the system\'s record of each decision, and <resolved_actions> marks the same entries JUST DECIDED. Reply as the Resuming section says.',
        };
    }

    public function getLabel(): string
    {
        return match ($this) {
            self::Typed => __('Typed'),
            self::Greeting => __('Greeting'),
            self::Resume => __('Resume'),
            self::DataArrived => __('Data arrived'),
        };
    }

    public function getColor(): string
    {
        return $this->isTyped() ? 'gray' : 'warning';
    }
}
