<?php

declare(strict_types=1);

namespace App\Lookup;

use App\Enum\ItemKind;
use App\Support\Barcode;
use App\Support\Row;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Open Library (sans clé) : complète la BnF pour les éditions étrangères. */
#[AsTaggedItem(priority: 80)]
final readonly class OpenLibrarySource implements Source
{
    public function __construct(private HttpClientInterface $lookupClient)
    {
    }

    public function label(): string
    {
        return 'Open Library';
    }

    public function isReady(): bool
    {
        return true;
    }

    public function byBarcode(string $code, ?ItemKind $kind): array
    {
        if (!Barcode::isIsbn($code)) {
            return [];
        }
        $data = $this->lookupClient->request('GET', 'https://openlibrary.org/api/books', ['query' => ['bibkeys' => 'ISBN:'.$code, 'jscmd' => 'data', 'format' => 'json']])->toArray();
        $book = Row::arr($data, 'ISBN:'.$code);
        if ('' === Row::str($book, 'title')) {
            return [];
        }
        $pages = Row::int($book, 'number_of_pages');

        return [new Suggestion(
            source: $this->label(),
            kind: ItemKind::Comic === $kind ? ItemKind::Comic : ItemKind::Book,
            title: Row::str($book, 'title'),
            creators: self::names($book, 'authors'),
            publisher: self::names($book, 'publishers'),
            year: Suggestion::year(Row::str($book, 'publish_date')),
            barcode: $code,
            coverUrl: [] === Row::arr($book, 'cover') ? null : self::cover($code),
            details: $pages > 0 && $pages <= 10000 ? ['pages' => $pages] : [],
        )];
    }

    public function byText(string $text, ItemKind $kind): array
    {
        if (ItemKind::Book !== $kind && ItemKind::Comic !== $kind) {
            return [];
        }
        $data = $this->lookupClient->request('GET', 'https://openlibrary.org/search.json', ['query' => ['q' => $text, 'limit' => 8, 'lang' => 'fr', 'fields' => 'title,author_name,first_publish_year,cover_i']])->toArray();
        $out = [];
        foreach (Row::rows($data, 'docs') as $doc) {
            $cover = Row::int($doc, 'cover_i');
            $out[] = new Suggestion(
                source: $this->label(),
                kind: $kind,
                title: Row::str($doc, 'title'),
                creators: implode(', ', \array_slice(array_filter(Row::arr($doc, 'author_name'), \is_string(...)), 0, 4)),
                year: Row::int($doc, 'first_publish_year') ?: null,
                coverUrl: $cover > 0 ? \sprintf('https://covers.openlibrary.org/b/id/%d-L.jpg', $cover) : null,
            );
        }

        return $out;
    }

    /** « default=false » : 404 si la couverture manque, au lieu d'une image vide. */
    public static function cover(string $isbn): string
    {
        return \sprintf('https://covers.openlibrary.org/b/isbn/%s-L.jpg?default=false', $isbn);
    }

    /** @param array<mixed> $book */
    private static function names(array $book, string $key): string
    {
        return implode(', ', array_filter(array_map(static fn (array $a): string => Row::str($a, 'name'), Row::rows($book, $key))));
    }
}
