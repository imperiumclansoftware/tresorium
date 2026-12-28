<?php

declare(strict_types=1);

namespace App\Tests\Functional;

final class CollectionTest extends ApiTestCase
{
    public function testLegoSetKeepsItsOwnFields(): void
    {
        $this->loginManager();
        $item = $this->item(['kind' => 'lego', 'title' => 'Faucon Millenium', 'reference' => '75192', 'price' => 849.99,
            'details' => ['theme' => 'Star Wars', 'pieces' => 7541, 'build' => 'En cours', 'missingPieces' => '2 tuiles grises', 'hasBox' => true, 'inconnu' => 'ignoré']]);

        self::assertSame(7541, self::at($item, 'details.pieces'));
        self::assertSame('En cours', self::at($item, 'build'));
        self::assertArrayNotHasKey('inconnu', self::arr($item, 'details'));
        self::assertSame(849.99, self::at($item, 'price'));
        self::assertNull(self::at($item, 'value'));
    }

    public function testInvalidInputIsRejected(): void
    {
        $this->loginManager();
        foreach ([
            ['kind' => 'lego', 'title' => 'x', 'details' => ['build' => 'Explosé']],
            ['kind' => 'lego', 'title' => 'x', 'details' => ['pieces' => 'beaucoup']],
            ['kind' => 'book', 'title' => '  '],
            ['kind' => 'book', 'title' => 'x', 'barcode' => '9782012101334'],
            ['kind' => 'book', 'title' => 'x', 'quantity' => 0],
            ['kind' => 'timbre', 'title' => 'x'],
            ['kind' => 'book', 'title' => 'x', 'locationId' => '01900000-0000-7000-8000-000000000000'],
        ] as $body) {
            $this->call('POST', '/api/items', $body, 422);
        }
        $id = self::str($this->item(), 'id');
        $this->call('PUT', "/api/items/$id", ['kind' => 'lego', 'title' => 'Dune'], 422);
    }

    public function testSearchIgnoresAccentsAndOrderAndFilters(): void
    {
        $this->loginManager();
        $this->item(['kind' => 'comic', 'title' => 'Le Domaine des dieux', 'seriesName' => 'Astérix', 'volume' => 17, 'creators' => 'René Goscinny']);
        $this->item(['kind' => 'comic', 'title' => 'La Serpe d’or', 'seriesName' => 'ASTERIX', 'volume' => 2]);
        $this->item(['kind' => 'video', 'title' => 'Astérix aux jeux olympiques', 'status' => 'wished']);

        $titles = fn (string $query): array => self::column($this->call('GET', "/api/items?$query"), 'items', 'title');
        self::assertSame(['Le Domaine des dieux'], $titles('q=DIEUX%20goscinny'));
        self::assertSame(['La Serpe d’or', 'Le Domaine des dieux'], $titles('q=asterix'));
        self::assertSame(['Astérix aux jeux olympiques'], $titles('status=wished'));
        self::assertSame([], $titles('kind=lego'));
        self::assertSame([], $titles('q=%25zzz'));
        // Même série malgré la casse et l'accent.
        self::assertSame(['Astérix'], self::column($this->call('GET', '/api/series'), 'items', 'name'));
        $this->call('GET', '/api/items?kind=timbre', [], 404);
        $this->call('GET', '/api/items?page=0', [], 404);
    }

    public function testSeriesMissingVolumesBecomeWishes(): void
    {
        $this->loginManager();
        foreach ([1, 2, 5] as $volume) {
            $last = $this->item(['kind' => 'comic', 'title' => "Tome $volume", 'seriesName' => 'Thorgal', 'volume' => $volume]);
        }
        $id = self::str($last, 'seriesId');
        self::assertSame([3, 4], self::at($this->call('GET', '/api/series'), 'items.0.missing'));
        self::assertSame([3, 4, 6, 7], self::at($this->call('PUT', "/api/series/$id", ['name' => 'Thorgal', 'total' => 7]), 'missing'));

        $after = $this->call('POST', "/api/series/$id/wish-missing", [], 201);
        self::assertSame([], self::at($after, 'missing'));
        self::assertSame([3, 4, 6, 7], self::at($after, 'wished'));

        $this->call('PUT', "/api/series/$id", ['name' => 'Thorgal', 'total' => 900]);
        $this->call('POST', "/api/series/$id/wish-missing", [], 422);
    }

    public function testRenamedSeriesIsFoundAndEmptySeriesDisappears(): void
    {
        $this->loginManager();
        $item = $this->item(['kind' => 'comic', 'title' => 'T1', 'seriesName' => 'Blake', 'volume' => 1]);
        $this->call('PUT', '/api/series/'.self::str($item, 'seriesId'), ['name' => 'Blake et Mortimer']);
        self::assertSame(1, self::at($this->call('GET', '/api/items?q=mortimer'), 'total'));
        $this->call('DELETE', '/api/items/'.self::str($item, 'id'), [], 204);
        self::assertSame([], self::at($this->call('GET', '/api/series'), 'items'));
    }

    public function testDuplicatesByBarcodeTitleOrSetNumber(): void
    {
        $this->loginManager();
        $this->item(['title' => 'Astérix le Gaulois', 'kind' => 'comic', 'volume' => 1, 'barcode' => '2-01-210133-X']);
        $this->item(['title' => 'Faucon', 'kind' => 'lego', 'reference' => '75192']);

        $count = fn (string $query): int => \count(self::arr($this->call('GET', "/api/items/duplicates?$query"), 'items'));
        self::assertSame(1, $count('barcode=9782012101333'));
        self::assertSame(1, $count('kind=comic&title=asterix%20le%20gaulois&volume=1'));
        self::assertSame(0, $count('kind=comic&title=asterix%20le%20gaulois&volume=2'));
        self::assertSame(1, $count('kind=lego&reference=75192'));
        self::assertSame(0, $count(''));
    }

    public function testLoanLifeCycle(): void
    {
        $this->loginManager();
        $id = self::str($this->item(), 'id');
        $loan = ['borrower' => 'Léa', 'lentOn' => '2026-01-10', 'dueOn' => '2026-02-10'];
        $lent = $this->call('POST', "/api/items/$id/loans", $loan, 201);
        self::assertTrue(self::at($lent, 'loan.late'));
        $this->call('POST', "/api/items/$id/loans", $loan, 409);
        self::assertSame(1, self::at($this->call('GET', '/api/items?lent=1'), 'total'));
        self::assertSame(['open' => 1, 'late' => 1], self::at($this->call('GET', '/api/stats'), 'loans'));

        self::assertNull(self::at($this->call('POST', '/api/loans/'.self::str($lent, 'loan.id').'/return'), 'loan'));
        self::assertSame(0, self::at($this->call('GET', '/api/items?lent=1'), 'total'));
        self::assertCount(1, self::arr($this->call('GET', '/api/loans'), 'returned'));
        $this->call('POST', "/api/items/$id/loans", ['dueOn' => '2025-01-01'] + $loan, 422);
        $wish = self::str($this->item(['status' => 'wished']), 'id');
        $this->call('POST', "/api/items/$wish/loans", $loan, 409);
    }

    public function testDeletingALocationKeepsItsItems(): void
    {
        $this->loginManager();
        $place = self::str($this->call('POST', '/api/locations', ['room' => 'Salon', 'name' => 'Étagère 1'], 201), 'id');
        $this->call('POST', '/api/locations', ['room' => 'Salon', 'name' => 'Étagère 1'], 409);
        $id = self::str($this->item(['locationId' => $place, 'quantity' => 2]), 'id');
        self::assertSame(2, self::at($this->call('GET', '/api/locations'), 'items.0.count'));
        $this->call('DELETE', "/api/locations/$place", [], 204);
        self::assertNull(self::at($this->call('GET', "/api/items/$id"), 'location'));
    }

    public function testFindsItemsWithoutPlaceOrSupport(): void
    {
        $this->loginManager();
        $place = self::str($this->call('POST', '/api/locations', ['room' => 'Salon', 'name' => 'Étagère 1'], 201), 'id');
        $this->item(['kind' => 'video', 'title' => 'Complet', 'locationId' => $place, 'details' => ['support' => 'DVD']]);
        $this->item(['kind' => 'video', 'title' => 'Film sans support', 'locationId' => $place]);
        $this->item(['kind' => 'music', 'title' => 'Disque sans support', 'details' => ['support' => '']]);
        $this->item(['kind' => 'game', 'title' => 'Jeu sans console', 'locationId' => $place]);
        $this->item(['kind' => 'game', 'title' => 'Jeu avec console', 'locationId' => $place, 'details' => ['platform' => 'Switch']]);
        $this->item(['kind' => 'book', 'title' => 'Livre à ranger']);
        $titles = fn (string $query): array => array_column(self::arr($this->call('GET', "/api/items?$query"), 'items'), 'title');

        self::assertSame(['Disque sans support', 'Livre à ranger'], $titles('noLocation=1'));
        self::assertSame(['Disque sans support', 'Film sans support', 'Jeu sans console'], $titles('noSupport=1'));
        self::assertSame(['Disque sans support'], $titles('noSupport=1&noLocation=1'));
        self::assertSame(['Jeu sans console'], $titles('noSupport=1&kind=game'));
        self::assertSame([], $titles('noSupport=1&kind=book'));
    }

    public function testStatsNeverInventAValue(): void
    {
        $this->loginManager();
        $this->item(['price' => 10, 'quantity' => 2]);
        $this->item(['title' => 'Estimé', 'price' => 10, 'value' => 25.5]);
        $this->item(['title' => 'Sans prix']);
        $this->item(['title' => 'Souhait', 'price' => 99, 'status' => 'wished']);
        $stats = $this->call('GET', '/api/stats');
        self::assertSame(['kind' => 'book', 'count' => 4, 'value' => 45.5, 'unpriced' => 1], self::at($stats, 'kinds.0'));
        self::assertSame(1, self::at($stats, 'wished'));
    }

    public function testCoverSearchSaysWhichKeyIsMissing(): void
    {
        $this->loginManager();
        self::assertSame(['items' => [], 'unavailable' => [], 'missingKey' => 'TMDB'], $this->call('GET', '/api/lookup/covers?q=dune&kind=video'));
        $this->call('GET', '/api/lookup/covers?q=dune', [], 422);
    }

    public function testPhotosAreReencodedOrderedAndRemoved(): void
    {
        $this->loginManager();
        $id = self::str($this->item(), 'id');
        $this->photo($id);
        $second = self::str($this->photo($id), 'photos.1');
        self::assertSame($second, self::at($this->call('PUT', "/api/photos/$second/cover"), 'coverId'));

        $this->client->request('GET', "/api/photos/$second/thumb");
        self::assertResponseHeaderSame('Content-Type', 'image/webp');
        $file = $this->client->getInternalResponse()->getContent();
        $size = getimagesizefromstring($file);
        self::assertIsArray($size);
        self::assertSame([480, 320], [$size[0], $size[1]]);

        self::assertCount(1, self::arr($this->call('DELETE', "/api/photos/$second"), 'photos'));
        $this->call('GET', "/api/photos/$second/full", [], 404);
        $this->photo($id, 422, '<svg xmlns="http://www.w3.org/2000/svg"><script>alert(1)</script></svg>');
        $this->photo($id, 422, '<?php echo 1;');
        $this->call('POST', "/api/items/$id/cover", ['url' => 'http://169.254.169.254/latest'], 502);
    }
}
