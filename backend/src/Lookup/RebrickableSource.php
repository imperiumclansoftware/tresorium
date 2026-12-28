<?php

declare(strict_types=1);

namespace App\Lookup;

use App\Enum\ItemKind;
use App\Support\Row;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Contracts\Cache\CacheInterface;
use Symfony\Contracts\Cache\ItemInterface;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/** Rebrickable (clé gratuite) : sets LEGO par numéro ou par nom. */
#[AsTaggedItem(priority: 90)]
final readonly class RebrickableSource implements Source
{
    private const string API = 'https://rebrickable.com/api/v3/lego/';

    public function __construct(private HttpClientInterface $lookupClient, private SourceKeys $keys, private CacheInterface $cache)
    {
    }

    public function label(): string
    {
        return 'Rebrickable';
    }

    public function isReady(): bool
    {
        return $this->keys->has('rebrickable_key');
    }

    public function byBarcode(string $code, ?ItemKind $kind): array
    {
        return [];
    }

    public function byText(string $text, ItemKind $kind): array
    {
        if (ItemKind::Lego !== $kind) {
            return [];
        }
        $out = [];
        foreach (Row::rows($this->get('sets/', ['search' => $text, 'page_size' => '15']), 'results') as $set) {
            $cover = Row::str($set, 'set_img_url');
            $pieces = Row::int($set, 'num_parts');
            $out[] = new Suggestion(
                source: $this->label(),
                kind: ItemKind::Lego,
                title: Row::str($set, 'name'),
                publisher: 'LEGO',
                year: Row::int($set, 'year') ?: null,
                // « 75192-1 » : le suffixe « -1 » n'est pas imprimé sur la boîte.
                reference: (string) preg_replace('/-1$/', '', Row::str($set, 'set_num')),
                coverUrl: '' === $cover ? null : $cover,
                details: ['theme' => $this->theme(Row::int($set, 'theme_id'))] + ($pieces > 0 ? ['pieces' => $pieces] : []),
            );
        }

        return $out;
    }

    private function theme(int $id): string
    {
        return $id < 1 ? '' : $this->cache->get('rebrickable_theme_'.$id, function (ItemInterface $item) use ($id): string {
            $item->expiresAfter(30 * 86400);

            return Row::str($this->get('themes/'.$id.'/', []), 'name');
        });
    }

    /**
     * @param array<string, string> $query
     *
     * @return array<mixed>
     */
    private function get(string $path, array $query): array
    {
        return $this->lookupClient->request('GET', self::API.$path, ['headers' => ['Authorization' => 'key '.$this->keys->get('rebrickable_key')], 'query' => $query])->toArray();
    }
}
