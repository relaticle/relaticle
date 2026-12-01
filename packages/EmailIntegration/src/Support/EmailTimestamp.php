<?php

declare(strict_types=1);

namespace Relaticle\EmailIntegration\Support;

use Carbon\CarbonInterface;
use Filament\Support\Facades\FilamentTimezone;

final readonly class EmailTimestamp
{
    public static function short(CarbonInterface $sentAt): string
    {
        $local = $sentAt->setTimezone(FilamentTimezone::get());

        return match (true) {
            $local->isToday() => $local->isoFormat('LT'),
            $local->isYesterday() => __('filament/pages/email-inbox.list_row.timestamp_yesterday', ['time' => $local->isoFormat('LT')]),
            $local->diffInDays() < 7 => $local->isoFormat('ddd'),
            $local->isCurrentYear() => $local->isoFormat(__('formats.iso.date_without_year')),
            default => $local->isoFormat('ll'),
        };
    }

    public static function full(CarbonInterface $sentAt): string
    {
        return $sentAt->setTimezone(FilamentTimezone::get())->isoFormat('ll · LT');
    }
}
