<?php

declare(strict_types=1);

namespace Relaticle\Chat\Http\Controllers;

use App\Models\User;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\JsonResponse;
use Relaticle\Chat\Enums\ProposalDockAct as Act;
use Relaticle\Chat\Http\Presenters\ProposalFieldForm;
use Relaticle\Chat\Http\Requests\ProposalDockRequest;
use Relaticle\Chat\Services\ProposalDock;
use Relaticle\Chat\Services\ProposalDockDecisions;
use Relaticle\Chat\Services\ProposalDockView;

final readonly class ProposalDockController
{
    public function __construct(private ProposalFieldForm $form) {}

    public function __invoke(ProposalDockRequest $request, #[CurrentUser] User $user): JsonResponse
    {
        $dock = new ProposalDock($user, $request->state());

        $this->act($dock, $request);

        // A decision changed the plan, so the card is read again and not from what the decision had loaded.
        $shown = new ProposalDock($user, $dock->state);
        $card = new ProposalDockView($shown)->forClient();

        return new JsonResponse([
            'state' => $shown->state,
            'card' => $card,
            'openField' => $card === null ? null : $this->form->open($shown),
            'events' => $dock->memory->events,
            'errors' => (object) $dock->memory->errors,
        ]);
    }

    private function act(ProposalDock $dock, ProposalDockRequest $request): void
    {
        $step = (string) $request->text('step');
        $code = (string) $request->text('code');
        $decisions = resolve(ProposalDockDecisions::class, ['dock' => $dock]);

        match ($request->act()) {
            Act::Show => $dock->show($request->text('id'), $request->text('model')),
            Act::EditField => $dock->openField($code, $request->text('step'), $request->index()),
            Act::SaveField => $dock->saveField($this->form->read($dock, $request->input('value'))),
            Act::CancelField => $dock->closeField(),
            Act::ToggleField => $dock->toggleField($code),
            Act::ToggleLeftOut => $dock->toggleLeftOut($step),
            Act::KeepLeftOut => $dock->keepLeftOut($request->steps()),
            Act::ToggleLeftOutRow => $dock->toggleLeftOutRow($step, (int) $request->index()),
            Act::ApproveAll => $decisions->approveAll(),
            Act::ApproveStep => $decisions->approveStep($step),
            Act::ApproveAlways => $decisions->approveAlways($step),
            Act::ApproveFromKeyboard => $decisions->approveFromKeyboard(),
            Act::CreateCurrent => $decisions->createCurrent(),
            Act::RejectStep => $decisions->rejectStep($step),
            Act::DiscardAll => $decisions->discardAll(),
            Act::DiscardCurrent => $decisions->discardCurrent(),
        };
    }
}
