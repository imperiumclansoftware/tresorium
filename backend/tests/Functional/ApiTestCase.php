<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Entity\User;
use App\Enum\Role;
use App\EventSubscriber\CsrfDoubleSubmitSubscriber;
use Doctrine\DBAL\Connection;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Cache\CacheItemPoolInterface;
use Symfony\Bundle\FrameworkBundle\KernelBrowser;
use Symfony\Bundle\FrameworkBundle\Test\WebTestCase;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\HttpFoundation\File\UploadedFile;

/** Base PostgreSQL réelle (migrations appliquées dans tests/bootstrap.php), vidée avant chaque test. */
abstract class ApiTestCase extends WebTestCase
{
    protected KernelBrowser $client;
    protected EntityManagerInterface $em;
    protected Connection $db;

    protected function setUp(): void
    {
        $this->client = self::createClient();
        $this->client->disableReboot();
        $em = self::getContainer()->get(EntityManagerInterface::class);
        \assert($em instanceof EntityManagerInterface);
        $this->em = $em;
        $this->db = $em->getConnection();
        $this->db->executeStatement('TRUNCATE app_user, item, series, location, loan, photo, source_key CASCADE');
        // Compteurs du limiteur de débit remis à zéro entre deux tests.
        $limiterCache = self::getContainer()->get('cache.rate_limiter');
        \assert($limiterCache instanceof CacheItemPoolInterface);
        $limiterCache->clear();
    }

    protected function user(string $name, Role $role = Role::Reader): User
    {
        $user = new User($name.'@example.test', $name);
        $user->setRoles($role->symfonyRoles());
        $this->em->persist($user);
        $this->em->flush();

        return $user;
    }

    protected function loginAs(User $user): void
    {
        $this->client->loginUser($user);
        $this->client->getCookieJar()->set(new Cookie(CsrfDoubleSubmitSubscriber::COOKIE, 'tok'));
    }

    /**
     * @param array<mixed> $body
     *
     * @return array<mixed>
     */
    protected function call(string $method, string $uri, array $body = [], int $expect = 200): array
    {
        $this->em->clear();
        $this->client->jsonRequest($method, $uri, $body, ['HTTP_X_XSRF_TOKEN' => 'tok']);
        self::assertResponseStatusCodeSame($expect);
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);

        return \is_array($data) ? $data : [];
    }

    /** Lit une valeur imbriquée : « items.0.name ». */
    protected static function at(mixed $data, string $path): mixed
    {
        foreach (explode('.', $path) as $key) {
            self::assertIsArray($data, "Chemin « $path » absent");
            self::assertArrayHasKey($key, $data);
            $data = $data[$key];
        }

        return $data;
    }

    /** Texte à un chemin donné. */
    protected static function str(mixed $data, string $path): string
    {
        $value = self::at($data, $path);
        self::assertIsString($value);

        return $value;
    }

    /**
     * Tableau à un chemin donné (« » = la racine).
     *
     * @return array<mixed>
     */
    protected static function arr(mixed $data, string $path = ''): array
    {
        $value = '' === $path ? $data : self::at($data, $path);
        self::assertIsArray($value);

        return $value;
    }

    /**
     * Valeurs d'une colonne d'une liste d'objets.
     *
     * @return list<mixed>
     */
    protected static function column(mixed $data, string $path, string $key): array
    {
        return array_map(static fn (mixed $row): mixed => self::at($row, $key), array_values(self::arr($data, $path)));
    }

    /** Compte de gestionnaire connecté. */
    protected function loginManager(): void
    {
        $this->loginAs($this->user('gerant', Role::Manager));
    }

    /**
     * Crée un objet et renvoie sa fiche.
     *
     * @param array<string, mixed> $fields
     *
     * @return array<mixed>
     */
    protected function item(array $fields = []): array
    {
        return $this->call('POST', '/api/items', $fields + ['kind' => 'book', 'title' => 'Dune'], 201);
    }

    /** @return array<mixed> fiche après l'envoi d'une image PNG */
    protected function photo(string $itemId, int $expect = 201, ?string $bytes = null): array
    {
        $path = (string) tempnam(sys_get_temp_dir(), 'img');
        if (null === $bytes) {
            $image = imagecreatetruecolor(900, 600);
            imagepng($image, $path);
        } else {
            file_put_contents($path, $bytes);
        }
        $this->em->clear();
        $this->client->request('POST', "/api/items/$itemId/photos", files: ['photo' => new UploadedFile($path, 'photo.png', 'image/png', test: true)], server: ['HTTP_X_XSRF_TOKEN' => 'tok']);
        self::assertResponseStatusCodeSame($expect);
        $data = json_decode((string) $this->client->getResponse()->getContent(), true);

        return \is_array($data) ? $data : [];
    }
}
