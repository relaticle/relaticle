<?php

declare(strict_types=1);

namespace App\Web\Auth\ViewModels;

use App\Support\Words;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;

/**
 * The page that asks for a code of the authenticator app, after a sign-in or before a sensitive change.
 */
final readonly class CodeChallengeViewModel implements ProvidesInertiaProperties
{
    /**
     * @param  ?string  $expired  why there is nothing left to answer
     * @param  array{url: string, label: string}  $exit
     */
    public function __construct(private string $heading, private ?string $account, private ?string $expired, private string $action, private array $exit) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        $request = $context->request;

        return [
            'heading' => $this->heading,
            'account' => $this->account,
            'expired' => $this->expired,
            'asksRecoveryCode' => $request->has('recovery') ? $request->boolean('recovery') : $request->session()->get('errors')?->has('recovery_code') === true,
            'action' => $this->action,
            'exit' => $this->exit,
            'strings' => Words::of('auth.mfa'),
        ];
    }
}
