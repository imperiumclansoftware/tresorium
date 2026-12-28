<?php

declare(strict_types=1);

namespace App\Lookup;

use App\Enum\ItemKind;
use App\Support\Barcode;
use App\Support\Text;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\AutowireIterator;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;

/** Interroge les sources l'une après l'autre ; une source en panne n'empêche pas les autres de répondre. */
final readonly class LookupService
{
    /** @param iterable<Source> $sources */
    public function __construct(
        #[AutowireIterator('app.lookup_source')] private iterable $sources,
        private TmdbSource $tmdb,
        private LoggerInterface $logger,
    ) {
    }

    /** @return array{barcode: ?string, items: list<Suggestion>, unavailable: list<string>, asked: list<string>} */
    public function find(string $query, ?ItemKind $kind): array
    {
        $barcode = Barcode::normalize($query);
        $items = $unavailable = $asked = [];
        foreach ($this->sources as $source) {
            if (!$source->isReady() || (null === $barcode && null === $kind)) {
                continue;
            }
            // Par code-barres, la première source qui répond suffit.
            if (null !== $barcode && [] !== $items) {
                break;
            }
            try {
                $items = [...$items, ...(null !== $barcode ? $source->byBarcode($barcode, $kind) : $source->byText($query, $kind))];
                $asked[] = $source->label();
            } catch (ExceptionInterface $e) {
                $this->logger->warning('Source de fiches indisponible.', ['source' => $source->label(), 'error' => $e::class]);
                $unavailable[] = $source->label();
            }
        }

        return ['barcode' => $barcode, 'items' => null === $barcode ? self::relevantFirst($items, $query) : array_map($this->withCover(...), $items), 'unavailable' => $unavailable, 'asked' => $asked];
    }

    /**
     * Couvertures seulement, pour un objet déjà décrit.
     *
     * @return array{items: list<Suggestion>, unavailable: list<string>, missingKey: ?string}
     */
    public function covers(string $query, ItemKind $kind): array
    {
        $missingKey = null;
        foreach ($this->sources as $source) {
            $needed = match ($kind) {
                ItemKind::Video => 'TMDB',
                ItemKind::Lego => 'Rebrickable',
                ItemKind::Game => 'IGDB',
                default => null,
            };
            if ($source->label() === $needed && !$source->isReady()) {
                $missingKey = $needed;
            }
        }
        if (ItemKind::Video !== $kind) {
            $found = $this->find($query, $kind);

            return ['items' => array_values(array_filter($found['items'], static fn (Suggestion $s): bool => null !== $s->coverUrl)), 'unavailable' => $found['unavailable'], 'missingKey' => $missingKey];
        }
        try {
            return ['items' => null === $missingKey ? $this->tmdb->posters($query) : [], 'unavailable' => [], 'missingKey' => $missingKey];
        } catch (ExceptionInterface $e) {
            $this->logger->warning('Source de fiches indisponible.', ['source' => 'TMDB', 'error' => $e::class]);

            return ['items' => [], 'unavailable' => ['TMDB'], 'missingKey' => null];
        }
    }

    /**
     * D'abord les fiches dont le titre, la série ou l'auteur contient tous les mots cherchés : la BnF cherche aussi
     * dans les notes. L'ordre des sources est gardé dans chaque groupe.
     *
     * @param list<Suggestion> $items
     *
     * @return list<Suggestion>
     */
    private static function relevantFirst(array $items, string $query): array
    {
        $words = explode(' ', Text::key($query));
        $matches = static function (Suggestion $s) use ($words): bool {
            $text = Text::key(implode(' ', [$s->title, $s->seriesName, $s->volume, $s->creators, $s->reference]));

            return array_all($words, static fn (string $word): bool => str_contains($text, $word));
        };

        return [...array_filter($items, $matches), ...array_filter($items, static fn (Suggestion $s): bool => !$matches($s))];
    }

    /** La BnF ne fournit pas d'image : couverture d'Open Library par ISBN, affiche TMDB par titre. */
    private function withCover(Suggestion $s): Suggestion
    {
        if (null !== $s->coverUrl) {
            return $s;
        }
        if (null !== $s->barcode && Barcode::isIsbn($s->barcode)) {
            return $s->withCover(OpenLibrarySource::cover($s->barcode));
        }
        if (ItemKind::Video === $s->kind && $this->tmdb->isReady()) {
            try {
                return $s->withCover($this->tmdb->poster($s->title, $s->year));
            } catch (ExceptionInterface) {
            }
        }

        return $s;
    }
}
