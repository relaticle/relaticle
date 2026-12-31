<?php

declare(strict_types=1);

namespace App\Web\Account\Controllers;

use App\Models\User;
use App\Support\Auth\EmailProbeLimiter;
use App\Support\EmailAddress;
use App\Support\Locales;
use App\Web\Account\Presenters\EmailChangeText;
use App\Web\Account\ViewModels\ProfileViewModel;
use Filament\Notifications\Notification;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;
use Laravel\Fortify\Contracts\UpdatesUserProfileInformation;
use Symfony\Component\HttpFoundation\Response as HttpResponse;

final readonly class ProfileController
{
    /** As much as the old page took. */
    private const int MAX_PHOTO_KILOBYTES = 12288;

    public function index(): Response
    {
        return Inertia::render('Account/Profile', resolve(ProfileViewModel::class));
    }

    // A new address only changes once its owner has proved who they are, so the rest is saved with the old one.
    public function update(Request $request, #[CurrentUser] User $user, UpdatesUserProfileInformation $update, EmailProbeLimiter $probes): HttpResponse
    {
        $request->merge(['email' => EmailAddress::canonicalize($request->string('email')->toString())]);
        $email = $request->string('email')->toString();
        $isNewEmail = $email !== $user->email;

        if ($isNewEmail) {
            $probes->hit($user);
        }

        $request->validate([
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->ignore($user->getKey())],
            'photo' => ['nullable', 'file', 'mimetypes:'.implode(',', User::PROFILE_PHOTO_MIME_TYPES), 'max:'.self::MAX_PHOTO_KILOBYTES],
        ]);

        $this->save($request, $user, $update);

        $isNewLanguage = $user->effectiveLocale() !== app()->getLocale();

        if ($isNewEmail) {
            Inertia::flash('emailChange', ['email' => $email, 'text' => EmailChangeText::for($user, $email), 'isNewLanguage' => $isNewLanguage]);

            return back();
        }

        if ($isNewLanguage) {
            Locales::within($user->effectiveLocale(), static fn (): Notification => Notification::make()->success()->title(__('Saved'))->send());

            return Inertia::location($request->headers->get('Referer', url()->previous()));
        }

        Inertia::flash('toast', ['status' => 'success', 'title' => __('Saved')]);

        return back();
    }

    private function save(Request $request, User $user, UpdatesUserProfileInformation $update): void
    {
        $photo = $request->file('photo')?->storePublicly(User::PROFILE_PHOTO_DIRECTORY, ['disk' => $user->profilePhotoDisk()]);

        try {
            $update->update($user, [...$request->only(['name', 'timezone', 'locale']), 'email' => $user->email, 'profile_photo_path' => $photo]);
        } catch (ValidationException $exception) {
            if (is_string($photo)) {
                Storage::disk($user->profilePhotoDisk())->delete($photo);
            }

            throw $exception;
        }
    }
}
