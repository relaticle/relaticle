<?php

declare(strict_types=1);

namespace App\Models;

use App\Casts\AsCanonicalEmail;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Scope;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUlids;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

/**
 * @property ?CarbonImmutable $expires_at
 * @property ?string $token
 * @property ?string $inviter_id
 */
#[Fillable([
    'email',
    'role',
    'expires_at',
    'inviter_id',
    'token',
])]
final class WorkspaceInvitation extends Model
{
    /** @use HasFactory<Factory<self>> */
    use HasFactory;

    use HasUlids;

    // Stops one authorized call queuing an unbounded number of mail sends.
    public const int MAX_INVITES_PER_SUBMISSION = 10;

    // Bounds cumulative volume per actor, which a per-call limit cannot: it counts
    // calls, not the emails each call queues.
    public const int MAX_INVITES_PER_WINDOW = 20;

    public const int INVITE_WINDOW_SECONDS = 60;

    public static function expiryDays(): int
    {
        return config()->integer('jetstream.invitation_expiry_days');
    }

    /**
     * @return BelongsTo<Workspace, $this>
     */
    public function workspace(): BelongsTo
    {
        return $this->belongsTo(Workspace::class);
    }

    /** @param Builder<self> $query */
    #[Scope]
    protected function unexpired(Builder $query): void
    {
        $query->where('expires_at', '>', now());
    }

    public function isExpired(): bool
    {
        if ($this->expires_at === null) {
            return true;
        }

        /** @var CarbonImmutable $expiresAt */
        $expiresAt = $this->expires_at;

        return $expiresAt->isPast();
    }

    public function isFor(User $user): bool
    {
        return Str::lower($user->email) === Str::lower($this->email);
    }

    // Stores the hash and a renewed expiry, returns the raw token to mail.
    // Single source of the token rules shared by the invite and resend paths.
    public function issueToken(): string
    {
        $rawToken = Str::random(40);

        $this->token = self::hashToken($rawToken);
        $this->expires_at = now()->addDays(self::expiryDays());

        return $rawToken;
    }

    public static function findByRawToken(string $rawToken): ?self
    {
        return self::query()->where('token', self::hashToken($rawToken))->first();
    }

    // Accepting deletes the row, so this lets the used link still reach the workspace it joined.
    public function rememberAcceptance(): void
    {
        if ($this->token === null) {
            return;
        }

        Cache::put(self::acceptanceKey($this->token), $this->workspace_id, $this->expires_at);
    }

    public static function acceptedWorkspaceId(string $rawToken): ?string
    {
        $workspaceId = Cache::get(self::acceptanceKey(self::hashToken($rawToken)));

        return is_string($workspaceId) ? $workspaceId : null;
    }

    private static function hashToken(string $rawToken): string
    {
        return hash('sha256', $rawToken);
    }

    private static function acceptanceKey(string $tokenHash): string
    {
        return "workspace-invitation-accepted:{$tokenHash}";
    }

    /**
     * @return BelongsTo<User, $this>
     */
    public function inviter(): BelongsTo
    {
        return $this->belongsTo(User::class, 'inviter_id');
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email' => AsCanonicalEmail::class,
            'expires_at' => 'datetime',
        ];
    }
}
