<?php

declare(strict_types=1);

namespace App\Web\Account\ViewModels;

use App\Features\AccountDeletion;
use App\Models\User;
use App\Support\Locales;
use App\Support\SameOriginUrl;
use App\Support\Words;
use App\Web\Account\Presenters\IdentityProps;
use App\Web\Account\Presenters\ProfileChoices;
use App\Web\Settings\Presenters\SettingsMenu;
use Illuminate\Container\Attributes\CurrentUser;
use Illuminate\Support\Facades\Storage;
use Inertia\ProvidesInertiaProperties;
use Inertia\RenderContext;
use Laravel\Pennant\Feature;

final readonly class ProfileViewModel implements ProvidesInertiaProperties
{
    public function __construct(
        #[CurrentUser] private User $user,
        private SettingsMenu $menu,
        private IdentityProps $identity,
    ) {}

    /**
     * @return array<string, mixed>
     */
    public function toInertiaProperties(RenderContext $context): array
    {
        return [
            'menu' => fn (): array => $this->menu->of($context->request),
            'profile' => fn (): array => [
                ...$this->user->only(['name', 'email', 'timezone']),
                'locale' => Locales::isListed($this->user->locale) ? $this->user->locale : null,
                'photo' => $this->photo(),
            ],
            'photoTypes' => User::PROFILE_PHOTO_MIME_TYPES,
            'timezones' => ProfileChoices::timezones(...),
            'locales' => ProfileChoices::locales(...),
            'identity' => fn (): array => $this->identity->for($this->user, $context->request),
            'graceDays' => Feature::active(AccountDeletion::class) ? config()->integer('relaticle.deletion.grace_period_days') : null,
            'strings' => [
                'title' => __('filament/panel.user_menu.profile'),
                ...array_replace_recursive(Words::of('profile'), ['form' => $this->pickerWords()]),
                ...IdentityProps::words(),
                'photo' => $this->photoWords(),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    private function pickerWords(): array
    {
        return [
            'search' => __('filament-forms::components.select.search_prompt'),
            'no_results' => __('filament-forms::components.select.no_search_results_message'),
            'clear' => __('custom-attributes::custom-attributes.values.clear_selection'),
        ];
    }

    /**
     * @return array<string, mixed>
     */
    private function photoWords(): array
    {
        // The old field puts the word that opens the files in a span of its own.
        [$drop, $browse] = explode('<span class="filepond--label-action">', __('Drag & Drop your files or <span class="filepond--label-action">Browse</span>'));

        return [
            'drop' => trim($drop),
            'browse' => strip_tags($browse),
            'no_image' => __('validation.image', ['attribute' => mb_strtolower(__('profile.form.profile_photo.label'))]),
            'edit' => Words::of('filament-forms::components.file_upload.editor'),
        ];
    }

    private function photo(): ?string
    {
        $path = $this->user->profile_photo_path;

        return $path === null ? null : SameOriginUrl::rewrite(Storage::disk($this->user->profilePhotoDisk())->url($path));
    }
}
