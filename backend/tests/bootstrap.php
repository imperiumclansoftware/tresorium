<?php

declare(strict_types=1);

use App\Kernel;
use Symfony\Bundle\FrameworkBundle\Console\Application;
use Symfony\Component\Console\Input\ArrayInput;
use Symfony\Component\Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

(new Dotenv())->bootEnv(dirname(__DIR__).'/.env');

// Schéma réel (index trigrammes, NULLS NOT DISTINCT) : les tests passent par les migrations, pas par SchemaTool.
$kernel = new Kernel('test', false);
$kernel->boot();
$application = new Application($kernel);
$application->setAutoExit(false);
if (0 !== $application->run(new ArrayInput(['command' => 'doctrine:migrations:migrate', '--no-interaction' => true, '--quiet' => true]))) {
    throw new RuntimeException('Migrations de la base de test en échec : PostgreSQL est-il démarré (docker compose up -d) ?');
}
$kernel->shutdown();
restore_exception_handler();
