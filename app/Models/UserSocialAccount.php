<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\AsCanonicalEmail;
use App\Enums\SocialiteProvider;
use Database\Factories\UserSocialAccountFactory;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Str;

final class UserSocialAccount extends Model
{
    /** @use HasFactory<UserSocialAccountFactory> */
    use HasFactory;

    use HasUlids;

    /**
     * @return BelongsTo<User, $this>
     */
    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    // Not a cast: rows of a provider we no longer support still exist, and every read of one would throw.
    public function provider(): SocialiteProvider
    {
        return SocialiteProvider::from($this->provider_name);
    }

    public function label(): string
    {
        return $this->email ?? __('auth.link.unnamed_account', [
            'provider' => $this->provider()->label(),
            'date' => $this->created_at?->isoFormat('LL'),
        ]);
    }

    public function maskedEmail(): ?string
    {
        if ($this->email === null) {
            return null;
        }

        $name = Str::before($this->email, '@');
        $shown = mb_strlen($name) > 3 ? mb_substr($name, 0, 2) : '';

        return $shown.'•••@'.Str::after($this->email, '@');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email' => AsCanonicalEmail::class,
        ];
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function available(Builder $query): void
    {
        $query->whereIn('provider_name', SocialiteProvider::available());
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function identifiedBy(Builder $query, string $providerName, string $providerId): void
    {
        $query->where('provider_name', $providerName)->where('provider_id', $providerId);
    }
}
