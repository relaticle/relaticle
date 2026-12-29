<?php

declare(strict_types=1);

namespace Relaticle\Chat\Enums;

/**
 * What a member can do on the approval card.
 */
enum ProposalDockAct: string
{
    case Show = 'show';
    case EditField = 'editField';
    case SaveField = 'saveField';
    case CancelField = 'cancelField';
    case ToggleField = 'toggleField';
    case ToggleLeftOut = 'toggleLeftOut';
    case KeepLeftOut = 'keepLeftOut';
    case ToggleLeftOutRow = 'toggleLeftOutRow';
    case ApproveAll = 'approveAll';
    case ApproveStep = 'approveStep';
    case ApproveAlways = 'approveAlways';
    case ApproveFromKeyboard = 'approveFromKeyboard';
    case CreateCurrent = 'createCurrent';
    case RejectStep = 'rejectStep';
    case DiscardAll = 'discardAll';
    case DiscardCurrent = 'discardCurrent';
}
