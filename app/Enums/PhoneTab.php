<?php

declare(strict_types=1);

namespace App\Enums;

use App\Filament\Pages\ChatConversation;
use App\Filament\Pages\Dashboard;
use App\Filament\Pages\Records;
use App\Filament\Pages\Search;
use App\Filament\Resources\TaskResource;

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
            self::Home => Dashboard::getNavigationLabel(),
            self::Records => Records::getNavigationLabel(),
            self::Search => Search::getNavigationLabel(),
            self::Tasks => TaskResource::getNavigationLabel(),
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
            self::Home => Dashboard::getUrl(),
            self::Records => Records::getUrl(),
            self::Search => Search::getUrl(),
            self::Tasks => TaskResource::getUrl(),
            self::Rela => ChatConversation::getUrl(),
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
            $roots = $tab === self::Records ? [$tab->url(), ...array_column(Records::destinations(), 'url')] : [$tab->url()];

            foreach (array_map(self::path(...), $roots) as $root) {
                if ($path === $root || ($tab !== self::Home && str_starts_with($path, "{$root}/"))) {
                    return $tab;
                }
            }
        }

        return self::Home;
    }

    private static function path(string $url): string
    {
        return rtrim((string) parse_url($url, PHP_URL_PATH), '/');
    }
}
