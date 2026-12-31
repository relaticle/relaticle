<?php

declare(strict_types=1);

namespace Relaticle\Chat\Http\Presenters;

use Relaticle\Chat\Data\ProposalDockState;
use Relaticle\Chat\Services\ProposalDock;
use Relaticle\Chat\Services\ProposalDockView;

/**
 * The React card that waits for a decision, as it stands after a click and as a chat opens with it.
 *
 * @phpstan-type Answer array{state: ProposalDockState, card: array<string, mixed>|null, openField: array<string, mixed>|null, events: list<array{name: string, detail: array<array-key, mixed>}>, errors: object}
 */
final readonly class ProposalAnswer
{
    public function __construct(private ProposalFieldForm $form) {}

    /**
     * @return Answer
     */
    public function of(ProposalDock $dock): array
    {
        // A decision changed the plan, so the card is read again and not from what the decision had loaded.
        $shown = new ProposalDock($dock->user, $dock->state);
        $card = new ProposalDockView($shown)->forClient();

        return [
            'state' => $shown->state,
            'card' => $card,
            'openField' => $card === null ? null : $this->form->open($shown),
            'events' => $dock->memory->events,
            'errors' => (object) $dock->memory->errors,
        ];
    }
}
