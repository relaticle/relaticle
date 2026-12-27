<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Filament\Infolists;

use App\Features\EmailIntegration;
use App\Models\Company;
use App\Models\Opportunity;
use App\Models\People;
use App\Models\User;
use Carbon\CarbonInterface;
use Closure;
use Filament\Infolists\Components\TextEntry;
use Filament\Schemas\Components\Icon;
use Filament\Schemas\Components\Livewire;
use Filament\Schemas\Components\Section;
use Illuminate\Support\Facades\Auth;
use Laravel\Pennant\Feature;
use Relaticle\EmailIntegration\Data\VisibleCommunicationIntelligence;
use Relaticle\EmailIntegration\Enums\ConnectionStrength;
use Relaticle\EmailIntegration\Livewire\CommunicationIntelligence;
use Relaticle\EmailIntegration\Services\EmailVisibilityService;

final class CommunicationIntelligenceInfolist
{
    public static function section(): Section
    {
        return Section::make(__('filament/communication-intelligence.heading'))
            ->visible(fn (): bool => Feature::active(EmailIntegration::class))
            ->collapsible()
            ->collapsed()
            ->schema([
                Livewire::make(CommunicationIntelligence::class)->lazyLoaded(),
            ]);
    }

    /**
     * Linking a coming meeting stores its start as the last interaction. Until it starts, read the real one.
     */
    public static function lastInteractionAt(People|Company|Opportunity $record): ?CarbonInterface
    {
        if (! $record->last_interaction_at?->isFuture()) {
            return $record->last_interaction_at;
        }

        return Feature::active(EmailIntegration::class) ? self::metrics($record)->lastInteractionAt() : null;
    }

    /**
     * @return array<int, TextEntry>
     */
    public static function entries(): array
    {
        $translationKey = 'filament/communication-intelligence';

        return [
            self::timestampEntry(
                'visible_first_interaction_at',
                'first_interaction',
                fn (People|Company|Opportunity $record): ?CarbonInterface => self::metrics($record)->firstInteractionAt(),
                'lucide-clock',
            ),
            self::timestampEntry(
                'visible_last_interaction_at',
                'last_interaction',
                fn (People|Company|Opportunity $record): ?CarbonInterface => self::metrics($record)->lastInteractionAt(),
                'lucide-clock',
            ),
            TextEntry::make('visible_connection_strength')
                ->label(__("{$translationKey}.fields.connection_strength.label"))
                ->beforeLabel(Icon::make('lucide-signal'))
                ->getStateUsing(fn (People|Company|Opportunity $record): ConnectionStrength => self::metrics($record)->connectionStrength)
                ->badge(),
            TextEntry::make('visible_strongest_connection')
                ->label(__("{$translationKey}.fields.strongest_connection.label"))
                ->beforeLabel(Icon::make('lucide-user'))
                ->getStateUsing(fn (People|Company|Opportunity $record): ?string => self::metrics($record)->strongestConnectionName)
                ->placeholder(__("{$translationKey}.fields.strongest_connection.placeholder")),
            self::timestampEntry(
                'visible_first_email_at',
                'first_email',
                fn (People|Company|Opportunity $record): ?CarbonInterface => self::metrics($record)->firstEmailAt,
                'lucide-mail',
            ),
            self::timestampEntry(
                'visible_last_email_at',
                'last_email',
                fn (People|Company|Opportunity $record): ?CarbonInterface => self::metrics($record)->lastEmailAt,
                'lucide-mail',
            ),
            self::timestampEntry(
                'visible_first_calendar_at',
                'first_calendar',
                fn (People|Company|Opportunity $record): ?CarbonInterface => self::metrics($record)->firstMeetingAt,
                'lucide-calendar',
            ),
            self::timestampEntry(
                'visible_last_calendar_at',
                'last_calendar',
                fn (People|Company|Opportunity $record): ?CarbonInterface => self::metrics($record)->lastMeetingAt,
                'lucide-calendar',
            ),
            self::timestampEntry(
                'visible_next_calendar_at',
                'next_calendar',
                fn (People|Company|Opportunity $record): ?CarbonInterface => self::metrics($record)->nextMeetingAt,
                'lucide-calendar',
                withTime: true,
            ),
        ];
    }

    /**
     * @param  Closure(People|Company|Opportunity): ?CarbonInterface  $state
     */
    private static function timestampEntry(
        string $name,
        string $field,
        Closure $state,
        string $icon,
        bool $withTime = false,
    ): TextEntry {
        $entry = TextEntry::make($name)
            ->label(__("filament/communication-intelligence.fields.{$field}.label"))
            ->beforeLabel(Icon::make($icon))
            ->getStateUsing($state)
            ->placeholder(__("filament/communication-intelligence.fields.{$field}.placeholder"));

        if ($withTime) {
            return $entry->dateTime();
        }

        return $entry->date();
    }

    /**
     * Filament evaluates each TextEntry and the collapsed callback separately, and
     * schema components do not share loaded infolist state. Cache on the current
     * request, keyed by record and viewer, so one render runs the aggregates once
     * without leaking across records, users, Livewire requests, or tests.
     */
    private static function metrics(People|Company|Opportunity $record): VisibleCommunicationIntelligence
    {
        /** @var User $viewer */
        $viewer = Auth::user();

        $key = sprintf(
            'email-integration.visible-communication-intelligence.%s.%s.%s',
            $record::class,
            $record->getKey(),
            $viewer->getKey(),
        );

        $cached = request()->attributes->get($key);

        if ($cached instanceof VisibleCommunicationIntelligence) {
            return $cached;
        }

        $metrics = resolve(EmailVisibilityService::class)->visibleCommunicationIntelligence($record, $viewer);
        request()->attributes->set($key, $metrics);

        return $metrics;
    }
}
