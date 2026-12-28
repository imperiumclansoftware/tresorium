<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Enum\Role;
use App\EventSubscriber\CsrfDoubleSubmitSubscriber;
use PHPUnit\Framework\Attributes\DataProvider;
use Symfony\Component\BrowserKit\Cookie;

final class ApiSecurityTest extends ApiTestCase
{
    public function testSecurityHeadersAndCsrfCookie(): void
    {
        $this->client->request('GET', '/api/health');

        self::assertResponseIsSuccessful();
        self::assertResponseHeaderSame('X-Content-Type-Options', 'nosniff');
        self::assertResponseHeaderSame('X-Frame-Options', 'DENY');
        self::assertResponseHasHeader('Content-Security-Policy');
        self::assertResponseHasCookie(CsrfDoubleSubmitSubscriber::COOKIE);
    }

    #[DataProvider('protectedRoutes')]
    public function testApiRequiresAuthentication(string $uri): void
    {
        $this->client->request('GET', $uri);

        self::assertResponseStatusCodeSame(401);
    }

    /** @return iterable<array{string}> */
    public static function protectedRoutes(): iterable
    {
        foreach (['/api/me', '/api/items', '/api/stats', '/api/loans', '/api/series', '/api/locations', '/api/lookup?q=dune', '/api/admin/users', '/api/admin/sources'] as $uri) {
            yield $uri => [$uri];
        }
    }

    public function testUnsafeRequestWithoutCsrfHeaderIsRejected(): void
    {
        $this->client->jsonRequest('POST', '/api/login', ['email' => 'a@example.test', 'password' => 'x']);

        self::assertResponseStatusCodeSame(403);
    }

    public function testLoginWithBadCredentialsReturnsGeneric401(): void
    {
        $this->client->getCookieJar()->set(new Cookie(CsrfDoubleSubmitSubscriber::COOKIE, 'tok'));
        $this->call('POST', '/api/login', ['email' => 'unknown@example.test', 'password' => 'x'], 401);
    }

    public function testReaderSeesEverythingButChangesNothing(): void
    {
        $this->loginManager();
        $id = self::str($this->item(), 'id');
        $photo = self::str($this->photo($id), 'photos.0');
        $location = self::str($this->call('POST', '/api/locations', ['room' => 'Salon', 'name' => 'Vitrine'], 201), 'id');
        $loan = self::str($this->call('POST', "/api/items/$id/loans", ['borrower' => 'Léa', 'lentOn' => '2026-01-01'], 201), 'loan.id');
        $series = self::str($this->item(['kind' => 'comic', 'title' => 'T1', 'seriesName' => 'Lanfeust', 'volume' => 1]), 'seriesId');

        $this->loginAs($this->user('lecteur'));
        foreach (['/api/items', "/api/items/$id", '/api/loans', '/api/series', '/api/locations', '/api/stats', "/api/photos/$photo/thumb"] as $uri) {
            $this->call('GET', $uri);
        }
        $item = ['kind' => 'book', 'title' => 'Piraté'];
        foreach ([
            ['POST', '/api/items', $item], ['PUT', "/api/items/$id", $item], ['DELETE', "/api/items/$id", []],
            ['POST', "/api/items/$id/photos", []], ['POST', "/api/items/$id/cover", ['url' => 'https://image.tmdb.org/x.jpg']],
            ['PUT', "/api/photos/$photo/cover", []], ['DELETE', "/api/photos/$photo", []],
            ['POST', "/api/items/$id/loans", ['borrower' => 'x', 'lentOn' => '2026-01-01']], ['POST', "/api/loans/$loan/return", []],
            ['POST', '/api/locations', ['room' => 'a', 'name' => 'b']], ['PUT', "/api/locations/$location", ['room' => 'a', 'name' => 'b']], ['DELETE', "/api/locations/$location", []],
            ['PUT', "/api/series/$series", ['name' => 'x']], ['POST', "/api/series/$series/wish-missing", []],
            ['GET', '/api/lookup?q=dune&kind=book', []], ['GET', '/api/lookup/cover?url=x', []], ['GET', '/api/lookup/covers?q=dune&kind=video', []],
        ] as [$method, $uri, $body]) {
            $this->call($method, $uri, $body, 403);
        }
    }

    public function testSourceKeysAreForAdminsAndNeverReturned(): void
    {
        $this->loginManager();
        $this->call('GET', '/api/admin/sources', [], 403);
        $this->call('PUT', '/api/admin/sources/tmdb_token', ['value' => 'x'], 403);

        $this->loginAs($this->user('boss', Role::Admin));
        $this->call('PUT', '/api/admin/sources/tmdb_token', ['value' => 'jeton-secret'], 204);
        self::assertSame(['tmdb_token' => true, 'rebrickable_key' => false, 'igdb_client_id' => false, 'igdb_client_secret' => false], $this->call('GET', '/api/admin/sources'));
        $stored = $this->db->fetchOne('SELECT ciphertext FROM source_key');
        self::assertIsString($stored);
        self::assertStringNotContainsString('jeton-secret', (string) base64_decode($stored, true));
        $this->call('PUT', '/api/admin/sources/tmdb_token', ['value' => ''], 204);
        self::assertFalse(self::at($this->call('GET', '/api/admin/sources'), 'tmdb_token'));
    }

    public function testOnlyAdminsManageAccounts(): void
    {
        $this->loginAs($this->user('member'));
        $this->call('GET', '/api/admin/users', [], 403);
        $this->call('POST', '/api/admin/users', ['email' => 'x@example.test', 'displayName' => 'xx', 'role' => 'admin'], 403);

        $admin = $this->user('boss', Role::Admin);
        $this->loginAs($admin);
        $created = $this->call('POST', '/api/admin/users', ['email' => 'New@example.test', 'displayName' => 'Nouveau'], 201);
        $password = self::at($created, 'temporaryPassword');
        $this->call('POST', '/api/admin/users', ['email' => 'new@example.test', 'displayName' => 'Autre'], 409);
        self::assertSame(1, $this->db->fetchOne("SELECT COUNT(*) FROM app_user WHERE email = 'new@example.test' AND password NOT LIKE ?", ['%'.(\is_string($password) ? $password : '').'%']));
        // Son propre rôle est verrouillé ; celui d'un autre membre change.
        $this->call('PUT', '/api/admin/users/'.$admin->getId().'/role', ['role' => 'reader'], 409);
        $this->call('DELETE', '/api/admin/users/'.$admin->getId(), [], 409);
        $id = $this->db->fetchOne("SELECT id FROM app_user WHERE email = 'new@example.test'");
        $this->call('PUT', '/api/admin/users/'.(\is_string($id) ? $id : '').'/role', ['role' => 'manager'], 204);
        self::assertSame('manager', self::at($this->call('POST', '/api/login', ['email' => 'new@example.test', 'password' => $password]), 'role'));
    }
}
