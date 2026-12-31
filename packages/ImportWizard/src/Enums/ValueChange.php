<?php

declare(strict_types=1);

namespace Relaticle\ImportWizard\Enums;

/**
 * What a member does with one value of a column in the review.
 */
enum ValueChange: string
{
    case Correct = 'correct';
    case Undo = 'undo';
    case Skip = 'skip';
    case Restore = 'restore';
}
