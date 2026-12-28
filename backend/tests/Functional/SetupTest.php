<?php

declare(strict_types=1);

namespace App\Tests\Functional;

use App\Enum\Role;
use App\EventSubscriber\CsrfDoubleSubmitSubscriber;
use App\Setup\SetupCode;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\BrowserKit\Cookie;
use Symfony\Component\Console\Tester\CommandTester;

final class SetupTest extends ApiTestCase
{
    private const string PASSWORD = 'Un-Jardin-Sous-La-Pluie-2027';

    private function code(): string
    {
        $code = self::getContainer()->get(SetupCode::class);
        \assert($code instanceof SetupCode);

        return $code->generate();
    }

    private function anonymous(): void
    {
        $this->client->getCookieJar()->clear();
        $this->client->getCookieJar()->set(new Cookie(CsrfDoubleSubmitSubscriber::COOKIE, 'tok'));
    }

    public function testFirstAdminIsCreatedOnceWithTheCodeFromTheLogs(): void
    {
        $this->anonymous();
        self::assertTrue($this->call('GET', '/api/setup')['pending']);
        $code = $this->code();

        $form = ['code' => 'AAAA-BBBB-CCCC-DDDD', 'email' => 'Clo@Example.test', 'displayName' => 'Clo', 'password' => self::PASSWORD];
        self::assertStringContainsString('Code d’installation incorrect', self::str($this->call('POST', '/api/setup', $form, 409), 'error'));
        $this->call('POST', '/api/setup', ['code' => $code, 'password' => 'court'] + $form, 422);

        // Code saisi en minuscules et sans tirets : accepté.
        $this->call('POST', '/api/setup', ['code' => strtolower(str_replace('-', ' ', $code))] + $form, 201);
        $me = $this->call('GET', '/api/me');
        self::assertSame('clo@example.test', $me['email']);
        self::assertSame('admin', $me['role']);

        // Une seule fois : ensuite, le formulaire est fermé, même avec un nouveau code.
        $this->anonymous();
        self::assertFalse($this->call('GET', '/api/setup')['pending']);
        $error = self::str($this->call('POST', '/api/setup', ['code' => $this->code(), 'email' => 'autre@example.test'] + $form, 409), 'error');
        self::assertStringContainsString('déjà terminée', $error);
        self::assertSame(1, $this->db->executeQuery('SELECT * FROM app_user')->rowCount());
    }

    public function testCodeGuessesAreThrottled(): void
    {
        $this->anonymous();
        $this->code();
        $form = ['email' => 'clo@example.test', 'displayName' => 'Clo', 'password' => self::PASSWORD];
        for ($i = 0; $i < 3; ++$i) {
            $this->call('POST', '/api/setup', ['code' => "ESSAI-$i"] + $form, 409);
        }
        $this->call('POST', '/api/setup', ['code' => 'ESSAI-4'] + $form, 429);
    }

    public function testStartupCommandPrintsACodeOnlyWhileNoAccountExists(): void
    {
        $kernel = self::$kernel;
        self::assertNotNull($kernel);
        $tester = new CommandTester((new Application($kernel))->find('app:setup:code'));
        $tester->execute([]);
        self::assertMatchesRegularExpression('/INSTALLATION : code d’installation = [2-9A-Z]{4}(-[2-9A-Z]{4}){3}/u', $tester->getDisplay());

        $this->user('clo', Role::Admin);
        $tester->execute([]);
        self::assertSame('', $tester->getDisplay());
    }
}
