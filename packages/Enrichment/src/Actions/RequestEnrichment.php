<?php

declare(strict_types=1);

namespace Relaticle\Enrichment\Actions;

use App\Models\People;
use App\Models\User;
use DomainException;
use Relaticle\Enrichment\EnrichmentAccess;
use Relaticle\Enrichment\LinkedInPilot;
use Relaticle\Enrichment\LinkedInReview;
use Relaticle\Enrichment\LinkedInUsage;

final readonly class RequestEnrichment
{
    public function __construct(private LinkedInPilot $pilot) {}

    public function execute(User $user, People $person): LinkedInReview
    {
        $review = LinkedInReview::lock($person)->get(function () use ($user, $person): LinkedInReview {
            $inputs = $this->pilot->inputs($user, $person);
            throw_unless($inputs, DomainException::class, 'restricted');
            $active = LinkedInReview::active($user, $person);
            if ($active instanceof LinkedInReview) {
                if (EnrichmentAccess::connection($user) !== 'panel' && $active->fingerprint === $inputs->fingerprint()) {
                    return $active;
                }

                LinkedInReview::discard($user, $person, $active->id);
            }

            throw_if(new LinkedInUsage($person->workspace_id, LinkedInPilot::allowance($person->workspace_id))->exhausted(), DomainException::class, 'limit');

            return LinkedInReview::start($user, $person, $inputs);
        });

        throw_unless($review, DomainException::class, 'busy');

        return $review;
    }
}
