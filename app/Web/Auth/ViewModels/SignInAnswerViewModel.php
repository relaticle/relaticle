<?php

declare(strict_types=1);

namespace App\Web\Auth\ViewModels;

use App\Data\Notice;
use App\Domain\Auth\Data\SignInMethod;
use App\Domain\Auth\Exceptions\SignupRefused;
use Illuminate\Contracts\Support\Arrayable;

/**
 * What the sign-in page does after a submit: ask for the next thing, say why not, or leave for `url`.
 *
 * @implements Arrayable<string, mixed>
 */
final readonly class SignInAnswerViewModel implements Arrayable
{
    /**
     * @param  ?string  $refusal  what analytics counts it as
     */
    private function __construct(
        private ?SignInMethod $method = null,
        private ?string $problem = null,
        private ?string $refusal = null,
        private ?Notice $notice = null,
        private ?string $url = null,
    ) {}

    public static function ask(SignInMethod $method): self
    {
        return new self(method: $method);
    }

    public static function refuse(SignupRefused $refused, ?SignInMethod $method = null): self
    {
        return new self(method: $method, problem: $refused->reason(), refusal: $refused->refusal()->value);
    }

    public static function wait(Notice $notice, ?string $refusal = null): self
    {
        return new self(refusal: $refusal, notice: $notice);
    }

    public static function leaveFor(string $url): self
    {
        return new self(url: $url);
    }

    /**
     * @return array<string, mixed>
     */
    public function toArray(): array
    {
        return [
            'method' => $this->method instanceof SignInMethod ? [
                'step' => $this->method->step->value,
                'hasPassword' => $this->method->hasPassword,
                'provider' => $this->method->provider?->label(),
            ] : null,
            'problem' => $this->problem,
            'refusal' => $this->refusal,
            'notice' => $this->notice,
            'url' => $this->url,
        ];
    }
}
