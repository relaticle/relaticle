<?php

declare(strict_types=1);

namespace App\Web\Home\Presenters;

use App\Models\User;
use Illuminate\Support\Facades\Date;

final readonly class Greeting
{
    public static function of(User $user): string
    {
        $firstName = ['name' => explode(' ', $user->name)[0]];

        // The browser reports its timezone only after the first render, so the
        // local hour is unknown on the very first visit: greet without the clock.
        if ($user->timezone === null) {
            return __('Welcome, :name.', $firstName);
        }

        $hour = Date::now($user->effectiveTimezone())->hour;

        return match (true) {
            $hour < 12 => __('Good morning, :name.', $firstName),
            $hour < 18 => __('Good afternoon, :name.', $firstName),
            default => __('Good evening, :name.', $firstName),
        };
    }
}
