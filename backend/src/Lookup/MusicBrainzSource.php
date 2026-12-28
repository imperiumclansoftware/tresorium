<?php

declare(strict_types=1);

namespace App\Lookup;

use App\Enum\ItemKind;
use App\Support\Barcode;
use App\Support\Row;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** MusicBrainz (sans clé), pochettes par Cover Art Archive. */
#[AsTaggedItem(priority: 60)]
final readonly class MusicBrainzSource implements Source
{
    public function __construct(private HttpClientInterface $lookupClient)
    {
    }

    public function label(): string
    {
        return 'MusicBrainz';
    }

    public function isReady(): bool
    {
        return true;
    }

    public function byBarcode(string $code, ?ItemKind $kind): array
    {
        if (Barcode::isIsbn($code) || (null !== $kind && ItemKind::Music !== $kind)) {
            return [];
        }

        return $this->query('barcode:'.$code.(str_starts_with($code, '0') ? ' OR barcode:'.substr($code, 1) : ''));
    }

    public function byText(string $text, ItemKind $kind): array
    {
        // Mots seuls : pas d'opérateur Lucene.
        $words = trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text));

        return ItemKind::Music === $kind && '' !== $words ? $this->query(\sprintf('release:(%1$s) OR artist:(%1$s)', $words)) : [];
    }

    /** @return list<Suggestion> */
    private function query(string $lucene): array
    {
        return self::parse($this->lookupClient->request('GET', 'https://musicbrainz.org/ws/2/release/', ['query' => ['query' => $lucene, 'fmt' => 'json', 'limit' => 10]])->toArray());
    }

    /**
     * @param array<mixed> $data
     *
     * @return list<Suggestion>
     */
    public static function parse(array $data): array
    {
        $out = [];
        foreach (Row::rows($data, 'releases') as $release) {
            $id = Row::str($release, 'id');
            $format = Row::str(Row::rows($release, 'media')[0] ?? [], 'format');
            $label = Row::rows($release, 'label-info')[0] ?? [];
            $tracks = Row::int($release, 'track-count');
            $out[] = new Suggestion(
                source: 'MusicBrainz',
                kind: ItemKind::Music,
                title: Row::str($release, 'title'),
                creators: implode('', array_map(static fn (array $a): string => Row::str($a, 'name').Row::str($a, 'joinphrase'), Row::rows($release, 'artist-credit'))),
                publisher: Row::str(Row::arr($label, 'label'), 'name'),
                year: Suggestion::year(Row::str($release, 'date')),
                barcode: Barcode::normalize(Row::str($release, 'barcode')),
                reference: Row::str($label, 'catalog-number'),
                coverUrl: 1 === preg_match('/^[0-9a-f-]{36}$/', $id) ? "https://coverartarchive.org/release/$id/front-500" : null,
                details: ['support' => match (true) {
                    str_contains($format, '7"') => 'Vinyle 45 tours',
                    str_contains($format, 'Vinyl') => 'Vinyle 33 tours',
                    str_contains($format, 'SACD') => 'SACD',
                    str_contains($format, 'CD') => 'CD',
                    str_contains($format, 'Cassette') => 'Cassette',
                    default => '',
                }] + ($tracks > 0 ? ['tracks' => $tracks] : []),
            );
        }

        return $out;
    }
}
