<?php

declare(strict_types=1);

namespace App\Lookup;

use App\Enum\ItemKind;
use Symfony\Component\DependencyInjection\Attribute\AutoconfigureTag;

/** Une source de fiches en ligne. Les erreurs réseau (HttpClient ExceptionInterface) remontent : LookupService les gère. */
#[AutoconfigureTag('app.lookup_source')]
interface Source
{
    public function label(): string;

    /** Faux si une clé manque : la source est ignorée. */
    public function isReady(): bool;

    /** @return list<Suggestion> $code est un EAN-13 / EAN-8 normalisé ; $kind est null quand la famille est inconnue */
    public function byBarcode(string $code, ?ItemKind $kind): array;

    /** @return list<Suggestion> */
    public function byText(string $text, ItemKind $kind): array;
}
