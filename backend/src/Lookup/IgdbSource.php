<?php

declare(strict_types=1);

namespace App\Lookup;

use App\Enum\ItemKind;
use App\Support\Row;
use App\Support\Text;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** IGDB (application Twitch gratuite) : jeux vidéo. */
#[AsTaggedItem(priority: 90)]
final readonly class IgdbSource implements Source
{
    private const int KEPT = 12;

    public function __construct(private HttpClientInterface $lookupClient, private SourceKeys $keys, private CacheInterface $cache)
    {
    }

    public function label(): string
    {
        return 'IGDB';
    }

    public function isReady(): bool
    {
        return $this->keys->has('igdb_client_id') && $this->keys->has('igdb_client_secret');
    }

    public function byBarcode(string $code, ?ItemKind $kind): array
    {
        return [];
    }

    public function byText(string $text, ItemKind $kind): array
    {
        $words = trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text));
        if (ItemKind::Game !== $kind || '' === $words) {
            return [];
        }
        $id = $this->keys->get('igdb_client_id');
        $games = $this->lookupClient->request('POST', 'https://api.igdb.com/v4/games', [
            'headers' => ['Client-ID' => $id, 'Content-Type' => 'text/plain'],
            'auth_bearer' => $this->token($id),
            'body' => \sprintf('search "%s"; fields name,first_release_date,summary,cover.image_id,genres.name,involved_companies.developer,involved_companies.publisher,involved_companies.company.name,game_type,version_parent,total_rating_count; limit 50;', $words),
        ])->toArray();
        $out = [];
        foreach (\array_slice(self::rank(Row::rows(['games' => $games], 'games'), $text), 0, self::KEPT) as $game) {
            $image = Row::str(Row::arr($game, 'cover'), 'image_id');
            $released = Row::int($game, 'first_release_date');
            $company = static fn (string $role): string => implode(', ', array_map(static fn (array $c): string => Row::str(Row::arr($c, 'company'), 'name'), array_filter(Row::rows($game, 'involved_companies'), static fn (array $c): bool => true === ($c[$role] ?? null))));
            $out[] = new Suggestion(
                source: $this->label(),
                kind: ItemKind::Game,
                title: Row::str($game, 'name'),
                creators: $company('developer'),
                publisher: $company('publisher'),
                year: $released > 0 ? (int) gmdate('Y', $released) : null,
                description: Row::str($game, 'summary'),
                coverUrl: 1 === preg_match('/^\w+$/', $image) ? "https://images.igdb.com/igdb/image/upload/t_cover_big/$image.jpg" : null,
                details: ['genre' => mb_substr(implode(', ', array_map(static fn (array $g): string => Row::str($g, 'name'), Row::rows($game, 'genres'))), 0, 120)],
            );
        }

        return $out;
    }

    /**
     * IGDB mêle le jeu cherché à ses extensions, lots et modifications de fans : titre exact d'abord, puis titres
     * contenant tous les mots, puis nature du jeu, puis nombre de votes.
     *
     * @param list<array<mixed>> $games
     *
     * @return list<array<mixed>>
     */
    public static function rank(array $games, string $text): array
    {
        $wanted = Text::key($text);
        $score = static function (array $game) use ($wanted): array {
            $title = Text::key(Row::str($game, 'name'));
            $nature = self::nature($game);

            return [
                $title === $wanted && $nature < 3 ? 0 : 1,
                array_all(explode(' ', $wanted), static fn (string $word): bool => str_contains($title, $word)) ? 0 : 1,
                $nature,
                -Row::int($game, 'total_rating_count'),
            ];
        };
        usort($games, static fn (array $a, array $b): int => $score($a) <=> $score($b));

        return $games;
    }

    /**
     * 0 jeu complet, 1 édition, lot ou extension, 2 contenu à télécharger, 3 création de fans.
     *
     * @param array<mixed> $game
     */
    private static function nature(array $game): int
    {
        // Numéros de https://api.igdb.com/v4/game_types
        return match (Row::int($game, 'game_type')) {
            5, 12 => 3,
            1, 6, 7, 13, 14 => 2,
            2, 3, 4 => 1,
            default => 0 === Row::int($game, 'version_parent') ? 0 : 1,
        };
    }

    private function token(string $clientId): string
    {
        // La clé de cache suit les identifiants : un changement de secret demande un nouveau jeton.
        $secret = $this->keys->get('igdb_client_secret');

        return $this->cache->get('igdb_token_'.hash('sha256', $clientId.':'.$secret), function (ItemInterface $item) use ($clientId, $secret): string {
            $data = $this->lookupClient->request('POST', 'https://id.twitch.tv/oauth2/token', ['body' => ['client_id' => $clientId, 'client_secret' => $secret, 'grant_type' => 'client_credentials']])->toArray();
            $item->expiresAfter(max(60, Row::int($data, 'expires_in') - 3600));

            return Row::str($data, 'access_token');
        });
    }
}
