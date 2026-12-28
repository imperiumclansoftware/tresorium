<?php

declare(strict_types=1);

namespace App\Enum;

use App\Dto\Details;

/** Familles d'objets. Chaque famille a ses champs propres (Dto/Details), miroir de frontend/src/app/core/kinds.ts. */
enum ItemKind: string
{
    case Video = 'video';
    case Comic = 'comic';
    case Book = 'book';
    case Game = 'game';
    case Music = 'music';
    case Lego = 'lego';
    case Statue = 'statue';

    /** @return class-string */
    public function detailsClass(): string
    {
        return match ($this) {
            self::Video => Details\VideoDetails::class,
            self::Comic => Details\ComicDetails::class,
            self::Book => Details\BookDetails::class,
            self::Game => Details\GameDetails::class,
            self::Music => Details\MusicDetails::class,
            self::Lego => Details\LegoDetails::class,
            self::Statue => Details\StatueDetails::class,
        };
    }
}
