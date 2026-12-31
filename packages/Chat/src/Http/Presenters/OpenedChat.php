<?php

declare(strict_types=1);

namespace Relaticle\Chat\Http\Presenters;

use App\Models\User;
use Relaticle\Chat\Data\ProposalDockState;
use Relaticle\Chat\Services\ProposalDock;
use Relaticle\Chat\Services\Transcript;

/**
 * A saved chat as React opens it, with the card that waits for a decision, so no empty place stands where it belongs.
 *
 * @phpstan-import-type Message from Transcript
 * @phpstan-import-type Answer from ProposalAnswer
 */
final readonly class OpenedChat
{
    public function __construct(private Transcript $transcript, private ProposalAnswer $answer) {}

    /**
     * @return array{messages: array<int, Message>, hasMore: bool, isTurnRunning: bool, isSetup: bool, proposal: Answer|null}
     */
    public function of(User $user, string $conversationId): array
    {
        $opened = $this->transcript->open($user, $conversationId);
        $waiting = Transcript::firstPendingCardId($opened['messages']);

        if ($waiting === null) {
            return [...$opened, 'proposal' => null];
        }

        $dock = new ProposalDock($user, new ProposalDockState);
        $dock->show($waiting);

        return [...$opened, 'proposal' => $this->answer->of($dock)];
    }
}
