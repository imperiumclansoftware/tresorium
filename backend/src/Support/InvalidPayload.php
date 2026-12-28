<?php

declare(strict_types=1);

namespace App\Support;

/** Données refusées par PayloadMapper ; le message est sûr à montrer (aucune valeur reçue n'y figure). */
final class InvalidPayload extends \RuntimeException
{
}
