<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Contracts;

use App\Models\User;
use Illuminate\Database\Eloquent\Model;
use Relaticle\Enrichment\Data\Candidate;
use Relaticle\Enrichment\Data\LookupInputs;
use Relaticle\Enrichment\Models\Enrichment;

interface Kind
{
    public function inputs(User $actor, Model $record, bool $automatic = false): ?LookupInputs;

    public function ceilingMicro(LookupInputs $inputs): int;

    public function lookup(Enrichment $row, Model $record, LookupInputs $inputs, int $deadline): ?Candidate;

    /** @return array<string, string> */
    public function selfSaving(Model $record, Candidate $candidate): array;

    /** @return list<string> */
    public function open(Model $record, Candidate $candidate): array;
}
