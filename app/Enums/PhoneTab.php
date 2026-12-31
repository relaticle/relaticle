<?php

declare(strict_types=1);

namespace App\Enums;

use App\Features\EmailIntegration;
use Laravel\Pennant\Feature;

enum PhoneTab: string
{
    case Home = 'home';
    case Records = 'records';
    case Search = 'search';
    case Tasks = 'tasks';
    case Rela = 'rela';

    public function label(): string
    {
        return match ($this) {
            self::Home => __('filament/navigation.items.dashboard'),
            self::Records => __('filament/panel.phone.records'),
            self::Search => __('filament/panel.phone.search'),
            self::Tasks => __('filament/resources/task.navigation_label'),
            self::Rela => (string) config('chat.assistant_name'),
        };
    }

    public function icon(): string
    {
        return match ($this) {
            self::Home => 'lucide-house',
            self::Records => 'lucide-layers',
            self::Search => 'lucide-search',
            self::Tasks => CrmEntity::Task->icon(),
            self::Rela => 'lucide-messages-square',
        };
    }

    public function url(): string
    {
        return match ($this) {
            self::Home => route('app.home'),
            self::Records => route('app.records'),
            self::Search => route('app.search'),
            self::Tasks => route('app.tasks.index'),
            self::Rela => route('app.chats'),
        };
    }

    public function isRoot(string $url): bool
    {
        return self::path($url) === self::path($this->url());
    }

    public static function forUrl(string $url): self
    {
        $path = self::path($url);

        foreach (self::cases() as $tab) {
            $roots = $tab === self::Records ? [$tab->url(), ...self::recordTypes()] : [$tab->url()];

            foreach (array_map(self::path(...), $roots) as $root) {
                if ($path === $root || ($tab !== self::Home && str_starts_with($path, "{$root}/"))) {
                    return $tab;
                }
            }
        }

        return self::Home;
    }

    /**
     * The lists behind the Records tab. Tasks have a tab of their own.
     *
     * @return list<string>
     */
    private static function recordTypes(): array
    {
        $lists = [route('app.companies.index'), route('app.people.index'), route('app.opportunities.index'), route('app.notes.index')];

        return Feature::active(EmailIntegration::class) ? [...$lists, route('app.email')] : $lists;
    }

    private static function path(string $url): string
    {
        return rtrim((string) parse_url($url, PHP_URL_PATH), '/');
    }
}
