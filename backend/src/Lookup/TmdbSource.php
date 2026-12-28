<?php

declare(strict_types=1);

namespace App\Lookup;

use App\Enum\ItemKind;
use App\Support\Row;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** TMDB (jeton gratuit, usage non commercial) : affiches et réalisateurs. Affiches renouvelées avant 6 mois (ADR 0004). */
#[AsTaggedItem(priority: 90)]
final readonly class TmdbSource implements Source
{
    private const string API = 'https://api.themoviedb.org/3/';
    /** Au-delà, une requête de plus par résultat ralentirait trop la recherche. */
    private const int WITH_CREDITS = 6;

    public function __construct(private HttpClientInterface $lookupClient, private SourceKeys $keys)
    {
    }

    public function label(): string
    {
        return 'TMDB';
    }

    public function isReady(): bool
    {
        return $this->keys->has('tmdb_token');
    }

    public function byBarcode(string $code, ?ItemKind $kind): array
    {
        return [];
    }

    public function byText(string $text, ItemKind $kind): array
    {
        if (ItemKind::Video !== $kind) {
            return [];
        }
        $results = array_values(array_filter(Row::rows($this->get('search/multi', ['query' => $text]), 'results'), static fn (array $r): bool => \in_array(Row::str($r, 'media_type'), ['movie', 'tv'], true)));
        $results = \array_slice($results, 0, self::WITH_CREDITS);
        // Requêtes lancées ensemble, lues ensuite.
        $responses = array_map(fn (array $r) => $this->lookupClient->request('GET', self::API.Row::str($r, 'media_type').'/'.Row::int($r, 'id'), $this->options(['append_to_response' => 'credits'])), $results);
        $out = [];
        foreach ($results as $i => $result) {
            $out[] = $this->suggestion($result, $responses[$i]->toArray());
        }

        return $out;
    }

    /**
     * Toutes les affiches trouvées pour un titre (une seule requête, sans le détail de chaque film).
     *
     * @return list<Suggestion>
     */
    public function posters(string $title): array
    {
        $results = Row::rows($this->get('search/multi', ['query' => $title]), 'results');
        $short = trim(explode(' : ', $title)[0]);
        if ([] === $results && $short !== $title && '' !== $short) {
            // Titre complet de la BnF (« Titre : sous-titre ») inconnu de TMDB.
            $results = Row::rows($this->get('search/multi', ['query' => $short]), 'results');
        }
        $out = [];
        foreach ($results as $r) {
            if ('' !== Row::str($r, 'poster_path')) {
                $out[] = $this->suggestion($r, []);
            }
        }

        return $out;
    }

    /** Affiche d'un film ou d'une série, pour compléter une notice BnF. */
    public function poster(string $title, ?int $year): ?string
    {
        foreach (Row::rows($this->get('search/multi', ['query' => $title]), 'results') as $r) {
            $released = Suggestion::year(Row::str($r, 'release_date').' '.Row::str($r, 'first_air_date'));
            // Un DVD sort après le film : une année postérieure écarte un homonyme plus récent.
            if ('' !== Row::str($r, 'poster_path') && (null === $year || null === $released || $released <= $year)) {
                return self::image(Row::str($r, 'poster_path'));
            }
        }

        return null;
    }

    /**
     * @param array<mixed> $result
     * @param array<mixed> $detail
     */
    private function suggestion(array $result, array $detail): Suggestion
    {
        $credits = Row::arr($detail, 'credits');
        $directors = array_filter(Row::rows($credits, 'crew'), static fn (array $c): bool => 'Director' === Row::str($c, 'job'));
        $creators = [] === $directors ? Row::rows($detail, 'created_by') : $directors;
        $name = static fn (array $p): string => Row::str($p, 'name');
        $runtime = Row::int($detail, 'runtime');

        return new Suggestion(
            source: $this->label(),
            kind: ItemKind::Video,
            title: Row::str($result, 'title') ?: Row::str($result, 'name'),
            creators: implode(', ', array_map($name, \array_slice($creators, 0, 4))),
            year: Suggestion::year(Row::str($result, 'release_date').' '.Row::str($result, 'first_air_date')),
            description: Row::str($result, 'overview'),
            coverUrl: '' === Row::str($result, 'poster_path') ? null : self::image(Row::str($result, 'poster_path')),
            details: ['cast' => mb_substr(implode(', ', array_map($name, \array_slice(Row::rows($credits, 'cast'), 0, 8))), 0, 500)] + ($runtime > 0 ? ['runtime' => $runtime] : []),
        );
    }

    /**
     * @param array<string, string> $query
     *
     * @return array<mixed>
     */
    private function get(string $path, array $query): array
    {
        return $this->lookupClient->request('GET', self::API.$path, $this->options($query))->toArray();
    }

    /**
     * @param array<string, string> $query
     *
     * @return array<string, mixed>
     */
    private function options(array $query): array
    {
        return ['auth_bearer' => $this->keys->get('tmdb_token'), 'query' => ['language' => 'fr-FR'] + $query];
    }

    private static function image(string $path): string
    {
        return 'https://image.tmdb.org/t/p/w500'.$path;
    }
}
