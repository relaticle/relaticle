<?php

declare(strict_types=1);

namespace Relaticle\Sequences\Actions;

use App\Models\User;
use Relaticle\Sequences\Data\Step;
use Relaticle\Sequences\Exceptions\ExecutionRefused;
use Relaticle\Sequences\Models\Enrollment;

final readonly class DeliverStep
{
    public const string UNAVAILABLE = 'delivery';

    public function __construct(private CheckExecution $check) {}

    // The seam for unattended delivery: a step that passed every check is still held until delivery exists.
    public function execute(User $owner, Enrollment $enrollment, Step $step): never
    {
        $this->check->execute($owner, $enrollment, $step->id);

        throw new ExecutionRefused(self::UNAVAILABLE);
    }
}
