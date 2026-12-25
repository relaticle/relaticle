<?php

declare(strict_types=1);

use Laravel\Socialite\Two\User as SocialiteUser;

function makeSocialiteUser(string $id, string $name, ?string $email, bool $emailVerified = true, ?string $hostedDomain = null): SocialiteUser
{
    $user = new SocialiteUser;
    $user->id = $id;
    $user->name = $name;
    $user->email = $email;
    $user->setRaw(array_filter(['sub' => $id, 'email' => $email, 'email_verified' => $emailVerified, 'hd' => $hostedDomain], fn (mixed $value): bool => $value !== null));

    return $user;
}
