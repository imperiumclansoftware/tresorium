<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Enum\ItemKind;
use App\Lookup\BnfSource;
use App\Lookup\CoverFetcher;
use App\Lookup\IgdbSource;
use App\Lookup\MusicBrainzSource;
use App\Lookup\Suggestion;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;
use Symfony\Component\HttpClient\MockHttpClient;
use Symfony\Component\HttpClient\Response\MockResponse;

/** Notices réelles de la BnF (tests/fixtures/bnf-*.xml). */
final class LookupTest extends TestCase
{
    public function testDvd(): void
    {
        $s = self::bnf('dvd');
        self::assertSame(ItemKind::Video, $s->kind);
        self::assertSame("Le fabuleux destin d'Amélie Poulain", $s->title);
        self::assertSame('Jean-Pierre Jeunet', $s->creators);
        self::assertSame('TF1 vidéo', $s->publisher);
        self::assertSame(2010, $s->year);
        self::assertSame('3384442032803', $s->barcode);
        self::assertSame('DVD', $s->details['support']);
        self::assertSame(120, $s->details['runtime']);
        self::assertStringContainsString('Audrey Tautou', (string) $s->details['cast']);
    }

    public function testMangaWithSeriesAndVolume(): void
    {
        $s = self::bnf('manga');
        self::assertSame(ItemKind::Comic, $s->kind);
        self::assertSame(['Le guerrier libérateur', 'One piece', 103], [$s->title, $s->seriesName, $s->volume]);
        self::assertSame('Eiichirō Oda', $s->creators);
        self::assertSame(219, $s->details['pages']);
    }

    public function testOldComicWithoutClassification(): void
    {
        $s = self::bnf('bd-ancienne');
        self::assertSame([ItemKind::Comic, 1], [$s->kind, $s->volume]);
    }

    public function testGame(): void
    {
        $s = self::bnf('jeu');
        self::assertSame(ItemKind::Game, $s->kind);
        self::assertSame('The Legend of Zelda : Echoes of Wisdom', $s->title);
        self::assertSame('Nintendo Switch', $s->details['platform']);
        self::assertSame('0045496512415', $s->barcode);
    }

    public function testVinyl(): void
    {
        $s = self::bnf('vinyle');
        self::assertSame(ItemKind::Music, $s->kind);
        self::assertSame(['Random access memories', 'Daft punk', 'Columbia'], [$s->title, $s->creators, $s->publisher]);
        self::assertSame(['support' => 'Vinyle 33 tours', 'discs' => 3], $s->details);
    }

    public function testBook(): void
    {
        $s = self::bnf('livre');
        self::assertSame(ItemKind::Book, $s->kind);
        self::assertStringContainsStringIgnoringCase('petit prince', $s->title);
        self::assertStringContainsString('Saint-Exupéry', $s->creators);
    }

    public function testBrokenXmlGivesNothing(): void
    {
        self::assertSame([], BnfSource::parse('<oups', null));
        self::assertSame([], BnfSource::parse('', null));
    }

    public function testIgdbRanking(): void
    {
        // Ordre et valeurs réellement renvoyés par IGDB.
        $games = [
            ['name' => 'Mario Kart 8: Mercedez-Benz X Mario Kart 8', 'game_type' => 1],
            ['name' => 'Super Mario Kart 8', 'game_type' => 5],
            ['name' => 'Mario Kart 8 Deluxe: Booster Course Pass', 'game_type' => 3, 'total_rating_count' => 22],
            ['name' => 'Mario Kart 8: Limited Edition', 'game_type' => 0, 'version_parent' => 2350],
            ['name' => 'Mario Kart 8 Deluxe', 'game_type' => 10, 'total_rating_count' => 653],
            ['name' => 'Mario Kart 8', 'game_type' => 5, 'total_rating_count' => 9999],
            ['name' => 'Mario Kart 8', 'game_type' => 0, 'total_rating_count' => 694],
        ];
        $ranked = IgdbSource::rank($games, 'mario kart 8');
        self::assertSame([
            'Mario Kart 8', 'Mario Kart 8 Deluxe', 'Mario Kart 8 Deluxe: Booster Course Pass', 'Mario Kart 8: Limited Edition',
            'Mario Kart 8: Mercedez-Benz X Mario Kart 8', 'Mario Kart 8', 'Super Mario Kart 8',
        ], array_column($ranked, 'name'));
        self::assertSame(694, $ranked[0]['total_rating_count'] ?? null);
        self::assertSame('Mario Kart 8 Deluxe', IgdbSource::rank($games, 'Mario Kart 8 : Deluxe')[0]['name'] ?? null);
    }

    public function testMusicBrainz(): void
    {
        $s = MusicBrainzSource::parse(['releases' => [[
            'id' => 'b84ee12a-09ef-421b-82de-0441a926375b', 'title' => 'Discovery', 'date' => '2001-03-12', 'barcode' => '724384960650', 'track-count' => 14,
            'artist-credit' => [['name' => 'Daft Punk']], 'label-info' => [['catalog-number' => '8496062', 'label' => ['name' => 'Virgin']]], 'media' => [['format' => 'CD']],
        ]]])[0];
        self::assertSame(['Discovery', 'Daft Punk', 'Virgin', 2001, '0724384960650'], [$s->title, $s->creators, $s->publisher, $s->year, $s->barcode]);
        self::assertSame(['support' => 'CD', 'tracks' => 14], $s->details);
    }

    #[DataProvider('urls')]
    public function testCoverHosts(string $url, bool $allowed): void
    {
        self::assertSame($allowed, CoverFetcher::isAllowed($url));
    }

    /** @return iterable<array{string, bool}> */
    public static function urls(): iterable
    {
        yield ['https://image.tmdb.org/t/p/w500/a.jpg', true];
        yield ['https://ia800.us.archive.org/a.jpg', true];
        yield ['http://image.tmdb.org/a.jpg', false];
        yield ['https://image.tmdb.org.pirate.test/a.jpg', false];
        yield ['https://archive.org@127.0.0.1/a.jpg', false];
        yield ['https://image.tmdb.org:8443/a.jpg', false];
        yield ['https://127.0.0.1/', false];
        yield ['file:///etc/passwd', false];
    }

    public function testRedirectToForbiddenHostIsNotFollowed(): void
    {
        $client = new MockHttpClient([new MockResponse('', ['http_code' => 302, 'redirect_url' => 'http://169.254.169.254/', 'response_headers' => ['Location: http://169.254.169.254/']])]);
        self::assertNull((new CoverFetcher($client))->fetch('https://covers.openlibrary.org/b/id/1-L.jpg'));
        self::assertSame(1, $client->getRequestsCount());
    }

    private static function bnf(string $name): Suggestion
    {
        $found = BnfSource::parse((string) file_get_contents(\dirname(__DIR__)."/fixtures/bnf-$name.xml"), null);
        self::assertNotEmpty($found, "Notice $name illisible");

        return $found[0];
    }
}
