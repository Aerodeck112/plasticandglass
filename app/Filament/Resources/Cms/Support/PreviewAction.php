<?php

namespace App\Filament\Resources\Cms\Support;

use App\View\Site\SiteData;
use Filament\Actions\Action;
use Illuminate\Database\Eloquent\Model;
use Throwable;

/**
 * "Previzualizează" / "Vezi pe site" for content with a public URL (Page, Service, Post, PortfolioItem).
 *
 * Published records open their public address. Unpublished ones open the same address with `?preview=1`, which the
 * public site only honours for a signed-in back-office user (see Site\SiteController::isPreview()) – visitors and
 * search engines still get a 404, and the previewed page carries a banner and `noindex`.
 */
class PreviewAction
{
    public static function make(string $name = 'preview'): Action
    {
        return Action::make($name)
            ->label(fn (Model $record): string => self::isPublic($record) ? 'Vezi pe site' : 'Previzualizează')
            ->icon('heroicon-o-eye')
            ->color('gray')
            ->url(fn (Model $record): ?string => self::urlFor($record))
            ->openUrlInNewTab()
            ->visible(fn (?Model $record): bool => $record !== null && $record->exists && self::urlFor($record) !== null);
    }

    public static function urlFor(Model $record): ?string
    {
        try {
            $url = filled($record->slug ?? null) ? SiteData::urlFor($record) : null;
        } catch (Throwable) {
            return null;
        }

        if ($url === null || self::isPublic($record)) {
            return $url;
        }

        return $url.(str_contains($url, '?') ? '&' : '?').'preview=1';
    }

    /** Whether visitors can see the record right now (the model's own `published` scope decides). */
    public static function isPublic(Model $record): bool
    {
        return $record->newQuery()->published()->whereKey($record->getKey())->exists();
    }
}
