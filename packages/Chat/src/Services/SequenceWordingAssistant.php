<?php

declare(strict_types=1);

namespace Relaticle\Chat\Services;

use App\Contracts\Entitlements;
use App\Models\User;
use App\Models\Workspace;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\RateLimiter;
use Relaticle\Chat\Enums\RefundCause;
use Relaticle\Chat\Jobs\GenerateSequenceWording;
use Relaticle\Sequences\Contracts\WordingAssistant;
use Relaticle\Sequences\Data\WordingRequest;
use Throwable;

final readonly class SequenceWordingAssistant implements WordingAssistant
{
    public function __construct(private ModelRegistry $registry, private CreditService $credits, private Entitlements $entitlements) {}

    public function availability(User $user): string
    {
        $workspace = $user->currentWorkspace;
        if (! $workspace || $this->registry->available() === [] || ! $this->entitlements->allowsAccess($workspace)) {
            return self::UNAVAILABLE;
        }

        return $this->entitlements->metersCredits($workspace) && ! $this->credits->hasCredits($workspace) ? self::NO_CREDITS : self::READY;
    }

    public function request(WordingRequest $request): string
    {
        $workspace = Workspace::query()->find($request->workspaceId);
        $user = $workspace instanceof Workspace ? User::query()->memberOf($workspace)->find($request->userId) : null;
        if (! $workspace instanceof Workspace || ! $user instanceof User) {
            return self::UNAVAILABLE;
        }
        $user->setRelation('currentWorkspace', $workspace);
        $availability = $this->availability($user);
        if ($availability !== self::READY) {
            return $availability;
        }
        $limit = $this->entitlements->chatRateLimit($workspace);
        if ($limit > 0 && ! RateLimiter::attempt("sequence-wording:$workspace->id:$user->id", $limit, static fn (): bool => true)) {
            return self::RATE_LIMITED;
        }
        if (! $this->credits->reserveCredit($workspace, GenerateSequenceWording::reservationKey($request->id), userId: $user->id)) {
            return self::NO_CREDITS;
        }
        try {
            Bus::dispatch(new GenerateSequenceWording($request));
        } catch (Throwable $error) {
            report($error);
            $this->credits->refundReservation($workspace, RefundCause::NotStarted, resolutionKey: GenerateSequenceWording::resolutionKey($request->id));

            return self::UNAVAILABLE;
        }

        return self::PENDING;
    }
}
