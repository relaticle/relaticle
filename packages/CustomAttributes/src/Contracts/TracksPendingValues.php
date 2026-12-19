<?php

declare(strict_types=1);

namespace Relaticle\CustomAttributes\Contracts;

interface TracksPendingValues
{
    public function isValuePending(string $attribute, string $record): bool;
}
