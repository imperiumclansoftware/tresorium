<?php

declare(strict_types=1);

namespace App\Lookup;

use App\Photo\PhotoStorage;
use Symfony\Contracts\HttpClient\Exception\ExceptionInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Télécharge une couverture. L'adresse vient du navigateur : seuls les serveurs d'images de nos sources sont admis,
 * et chaque redirection est revérifiée (pas de requête vers le réseau interne).
 */
final readonly class CoverFetcher
{
    private const array HOSTS = ['covers.openlibrary.org', 'coverartarchive.org', 'archive.org', 'image.tmdb.org', 'cdn.rebrickable.com', 'images.igdb.com'];
    private const int MAX_REDIRECTS = 5;

    public function __construct(private HttpClientInterface $lookupClient)
    {
    }

    public function fetch(string $url): ?string
    {
        try {
            for ($i = 0; $i <= self::MAX_REDIRECTS; ++$i) {
                if (!self::isAllowed($url)) {
                    return null;
                }
                $response = $this->lookupClient->request('GET', $url, [
                    'max_redirects' => 0,
                    'on_progress' => static function (int $received): void {
                        if ($received > PhotoStorage::MAX_BYTES) {
                            throw new \RuntimeException('Image trop lourde.');
                        }
                    },
                ]);
                $status = $response->getStatusCode();
                if ($status >= 300 && $status < 400) {
                    $next = $response->getInfo('redirect_url');
                    $url = \is_string($next) ? $next : '';

                    continue;
                }

                return 200 === $status ? $response->getContent() : null;
            }
        } catch (ExceptionInterface) {
        }

        return null;
    }

    public static function isAllowed(string $url): bool
    {
        $parts = parse_url($url);
        if (!\is_array($parts) || 'https' !== ($parts['scheme'] ?? '') || isset($parts['user']) || isset($parts['port'])) {
            return false;
        }
        $host = strtolower($parts['host'] ?? '');

        // Open Library et Cover Art Archive redirigent vers les serveurs d'archive.org.
        return \in_array($host, self::HOSTS, true) || str_ends_with($host, '.archive.org');
    }
}
