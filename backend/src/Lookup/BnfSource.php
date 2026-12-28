<?php

declare(strict_types=1);

namespace App\Lookup;

use App\Enum\ItemKind;
use App\Support\Barcode;
use App\Support\Text;
use Symfony\Component\DependencyInjection\Attribute\AsTaggedItem;
use Symfony\Contracts\HttpClient\HttpClientInterface;

/**
 * Catalogue de la Bibliothèque nationale de France (SRU, sans clé). Le dépôt légal couvre livres, BD, DVD, disques et
 * jeux vidéo, avec leurs codes-barres. Notices au format UNIMARC ; pas de couvertures.
 */
#[AsTaggedItem(priority: 100)]
final readonly class BnfSource implements Source
{
    private const string URL = 'https://catalogue.bnf.fr/api/SRU';
    /** Cadre de classement de la Bibliographie nationale : 805 = bandes dessinées. */
    private const string COMICS_CLASS = '805';
    /** Fonctions retenues comme auteurs ($4). */
    private const array ROLES = [
        'video' => ['300'],
        'comic' => ['070', '440', '690', '010', '100'],
        'book' => ['070', '440', '100'],
    ];
    /** Écriture dans la notice (abréviations comprises) → nom affiché ; du plus précis au plus général. */
    private const array PLATFORMS = [
        'Switch 2' => 'Nintendo Switch 2', 'Switch' => 'Nintendo Switch', 'PlayStation 5|PS ?5' => 'PlayStation 5', 'PlayStation 4|PS ?4' => 'PlayStation 4', 'PlayStation 3|PS ?3' => 'PlayStation 3',
        'PlayStation 2|PS ?2' => 'PlayStation 2', 'PlayStation Vita|PS ?Vita' => 'PlayStation Vita', 'PlayStation Portable|PSP' => 'PlayStation Portable', 'PlayStation' => 'PlayStation',
        'Xbox Series' => 'Xbox Series X', 'Xbox One' => 'Xbox One', 'Xbox 360' => 'Xbox 360', 'Xbox' => 'Xbox', 'Wii ?U' => 'Wii U', 'Wii' => 'Wii', '3DS' => 'Nintendo 3DS', 'Nintendo DS|NDS' => 'Nintendo DS',
        'GameCube' => 'GameCube', 'Game Boy Advance|GBA' => 'Game Boy Advance', 'Game ?Boy' => 'Game Boy', 'Nintendo 64|N64' => 'Nintendo 64', 'Dreamcast' => 'Dreamcast',
    ];

    public function __construct(private HttpClientInterface $lookupClient)
    {
    }

    public function label(): string
    {
        return 'BnF';
    }

    public function isReady(): bool
    {
        return true;
    }

    public function byBarcode(string $code, ?ItemKind $kind): array
    {
        // Les notices écrivent les codes commençant par 0 tantôt sur 13, tantôt sur 12 chiffres.
        $codes = str_starts_with($code, '0') ? $code.' '.substr($code, 1) : $code;
        $found = $this->query(\sprintf('bib.ean any "%s"', $codes), null, 3);
        if ([] === $found && Barcode::isIsbn($code)) {
            $found = $this->query(\sprintf('bib.isbn adj "%s"', $code), null, 3);
        }

        return $found;
    }

    public function byText(string $text, ItemKind $kind): array
    {
        $filter = match ($kind) {
            ItemKind::Comic, ItemKind::Book => ' and bib.doctype any "a"',
            ItemKind::Video => ' and bib.doctype any "h"',
            ItemKind::Music => ' and bib.doctype any "g"',
            ItemKind::Game => ' and bib.anywhere all "jeu vidéo"',
            default => null,
        };
        // Mots seuls : aucun guillemet ni opérateur ne passe dans la requête CQL.
        $words = trim((string) preg_replace('/[^\p{L}\p{N}]+/u', ' ', $text));

        return null === $filter || '' === $words ? [] : $this->query(\sprintf('bib.anywhere all "%s"%s', $words, $filter), $kind, 15);
    }

    /** @return list<Suggestion> */
    private function query(string $cql, ?ItemKind $wanted, int $limit): array
    {
        $xml = $this->lookupClient->request('GET', self::URL, ['query' => [
            'version' => '1.2', 'operation' => 'searchRetrieve', 'query' => $cql, 'recordSchema' => 'unimarcXchange', 'maximumRecords' => $limit,
        ]])->getContent();

        return self::parse($xml, $wanted);
    }

    /** @return list<Suggestion> */
    public static function parse(string $xml, ?ItemKind $wanted): array
    {
        $document = new \DOMDocument();
        // LIBXML_NONET, sans substitution d'entités : pas de XXE.
        if ('' === $xml || !@$document->loadXML($xml, \LIBXML_NONET)) {
            return [];
        }
        $out = [];
        foreach ($document->getElementsByTagNameNS('info:lc/xmlns/marcxchange-v2', 'record') as $node) {
            $suggestion = self::suggestion(new UnimarcRecord($node));
            // Un livre cherché comme BD (ou l'inverse) reste utile : le classement de la BnF n'est pas toujours rempli.
            $texts = [ItemKind::Comic, ItemKind::Book];
            if (null !== $suggestion && (null === $wanted || $suggestion->kind === $wanted || (\in_array($wanted, $texts, true) && \in_array($suggestion->kind, $texts, true)))) {
                $out[] = $suggestion;
            }
        }

        return $out;
    }

    private static function suggestion(UnimarcRecord $r): ?Suggestion
    {
        $comic = \in_array(self::COMICS_CLASS, $r->all('686', 'a'), true) || str_contains(Text::key(implode(' ', $r->all('608', 'a'))), 'bandes dessinees')
            // Notices anciennes sans classement : « texte de René Goscinny ; dessins d'Albert Uderzo ».
            || 1 === preg_match('/\b(dessins?|scenario)\b/', Text::key(implode(' ', [...$r->all('200', 'f'), ...$r->all('200', 'g')])));
        $format = $r->first('215', 'a');
        $kind = match ($r->type()) {
            'a' => $comic ? ItemKind::Comic : ItemKind::Book,
            'g' => ItemKind::Video,
            'j' => ItemKind::Music,
            'l' => ItemKind::Game,
            default => null,
        };
        $title = $r->first('200', 'a');
        if (null === $kind || '' === $title) {
            return null;
        }
        $part = trim(implode(' ', [$r->first('200', 'h'), $r->first('200', 'i')]));
        [$series, $volume] = self::series($r, $kind);
        // Annonces d'éditeurs : « One Piece - Édition originale - Tome 114 ».
        if (null === $volume && 1 === preg_match('/^(.+?) - (?:.+ - )?tome (\d{1,4})$/iu', $title, $m)) {
            [$title, $series, $volume] = [$m[1], $m[1], (int) $m[2]];
        }
        $publisher = $r->first('214', 'c') ?: $r->first('210', 'c');
        $code = $r->first('073', 'a') ?: $r->first('010', 'a');

        return new Suggestion(
            source: 'BnF',
            kind: $kind,
            title: self::clean('' === $part ? $title : $title.' : '.$part),
            creators: self::creators($r, $kind),
            publisher: self::clean((string) preg_replace('/\s*\[?(éd|distrib|prod)\.?.*$/iu', '', $publisher)),
            year: Suggestion::year(implode(' ', [...$r->all('214', 'd'), ...$r->all('210', 'd')])),
            barcode: Barcode::normalize($code),
            reference: ItemKind::Music === $kind ? $r->first('071', 'a') : '',
            seriesName: self::clean($series),
            volume: $volume,
            description: $r->first('330', 'a'),
            details: self::details($r, $kind, $format),
        );
    }

    /** @return array{string, ?int} */
    private static function series(UnimarcRecord $r, ItemKind $kind): array
    {
        // 461 = ensemble auquel appartient le tome ; 225 = collection, retenue pour une BD si elle est numérotée.
        foreach (ItemKind::Comic === $kind ? ['461', '225'] : ['461'] as $tag) {
            foreach ($r->fields($tag) as $field) {
                $name = $field['t'][0] ?? $field['a'][0] ?? '';
                $number = 1 === preg_match('/\d{1,4}/', $field['v'][0] ?? '', $m) ? (int) $m[0] : null;
                if ('' !== $name && ('461' === $tag || null !== $number)) {
                    return [$name, $number];
                }
            }
        }

        return ['', null];
    }

    private static function creators(UnimarcRecord $r, ItemKind $kind): string
    {
        $names = [];
        $roles = self::ROLES[$kind->value] ?? null;
        foreach (['700', '701', '702', '710'] as $tag) {
            foreach ($r->fields($tag) as $field) {
                $name = trim(($field['b'][0] ?? '').' '.($field['a'][0] ?? ''));
                if ('' !== $name && null !== $roles && [] !== array_intersect($field['4'] ?? [], $roles)) {
                    $names[] = $name;
                }
            }
        }
        if ([] !== $names) {
            return implode(', ', \array_slice(array_unique($names), 0, 5));
        }

        // Mention de responsabilité : « Daft punk, groupe instr. », « Jean-Pierre Jeunet, réal. », « texte de René Goscinny ».
        return self::clean((string) preg_replace(['/,\s*(groupe|duo|trio|quatuor|réal|scénario|comp|act|chant|interpr|dir|aut)\b.*$/iu', '/^(texte de|dessins? de|par|developed by|de)\s+/iu'], '', $r->first('200', 'f')));
    }

    /** @return array<string, string|int|bool> */
    private static function details(UnimarcRecord $r, ItemKind $kind, string $format): array
    {
        $pages = 1 === preg_match('/\(?(\d{1,5})(?:[-\d\s\[\].]*)\s*(?:p\b|pages)/u', $format, $m) ? ['pages' => (int) $m[1]] : [];
        $discs = 1 === preg_match('/^(\d+) disques?/', $format, $m) ? (int) $m[1] : null;
        switch ($kind) {
            case ItemKind::Comic:
            case ItemKind::Book:
                return $pages;
            case ItemKind::Video:
                $support = match (true) {
                    str_contains($format, '4K') || str_contains($format, 'Ultra HD') => 'Blu-ray 4K',
                    false !== stripos($format, 'blu-ray') => 'Blu-ray',
                    str_contains($format, 'DVD') => 'DVD',
                    str_contains($format, 'cass. vidéo') || str_contains($format, 'VHS') => 'VHS',
                    default => '',
                };
                $minutes = 1 === preg_match('/\(?(?:(\d+) h)?\s*(?:(\d+) min)?/', strstr($format, '(') ?: '', $m) ? 60 * (int) ($m[1] ?? 0) + (int) ($m[2] ?? 0) : 0;
                $cast = [];
                foreach ($r->fields('702') as $field) {
                    if (\in_array('005', $field['4'] ?? [], true)) {
                        $cast[] = trim(($field['b'][0] ?? '').' '.($field['a'][0] ?? ''));
                    }
                }

                return ['support' => $support, 'cast' => Text::limit(implode(', ', $cast), 500)] + ($minutes > 0 ? ['runtime' => $minutes] : []);
            case ItemKind::Music:
                $all = $format.' '.$r->first('215', 'c').' '.$r->first('215', 'd');
                $support = match (true) {
                    str_contains($all, '33 t') => 'Vinyle 33 tours',
                    str_contains($all, '45 t') => 'Vinyle 45 tours',
                    str_contains($all, 'cass') => 'Cassette',
                    str_contains($all, 'SACD') => 'SACD',
                    str_contains($all, 'compact') || str_contains($all, '12 cm') => 'CD',
                    default => '',
                };

                return ['support' => $support] + (null === $discs ? [] : ['discs' => $discs]);
            case ItemKind::Game:
                $hay = $r->first('071', 'b').' '.$format.' '.implode(' ', $r->all('337', 'a'));
                foreach (self::PLATFORMS as $pattern => $platform) {
                    if (1 === preg_match('/\b(?:'.$pattern.')\b/i', $hay)) {
                        return ['platform' => $platform];
                    }
                }

                return [];
            default:
                return [];
        }
    }

    /** Retire les crochets de catalogage. */
    private static function clean(string $text): string
    {
        return trim(str_replace(['[', ']'], '', $text), " ,;:/\u{a0}");
    }
}
