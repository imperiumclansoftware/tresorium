<?php

declare(strict_types=1);

namespace App\Lookup;

use App\Entity\SourceKey;
use Doctrine\ORM\EntityManagerInterface;
use Psr\Log\LoggerInterface;
use Symfony\Component\DependencyInjection\Attribute\Autowire;

/** Clés des sources, chiffrées en base (XSalsa20-Poly1305) avec une clé dérivée d'APP_SECRET. */
final readonly class SourceKeys
{
    public const array NAMES = ['tmdb_token', 'rebrickable_key', 'igdb_client_id', 'igdb_client_secret'];

    public function __construct(
        private EntityManagerInterface $em,
        #[Autowire('%kernel.secret%')] #[\SensitiveParameter] private string $appSecret,
        private LoggerInterface $logger,
    ) {
    }

    public function has(string $name): bool
    {
        return '' !== $this->get($name);
    }

    public function get(string $name): string
    {
        $row = $this->em->find(SourceKey::class, $name);
        if (null === $row) {
            return '';
        }
        $raw = (string) base64_decode($row->getCiphertext(), true);
        $nonce = substr($raw, 0, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
        $plain = \strlen($raw) > \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES ? sodium_crypto_secretbox_open(substr($raw, \SODIUM_CRYPTO_SECRETBOX_NONCEBYTES), $nonce, $this->key()) : false;
        if (false === $plain) {
            // APP_SECRET a changé : la clé est à saisir de nouveau.
            $this->logger->warning('Clé de source illisible, à saisir de nouveau.', ['source' => $name]);

            return '';
        }

        return $plain;
    }

    public function set(string $name, #[\SensitiveParameter] string $value): void
    {
        $row = $this->em->find(SourceKey::class, $name);
        if ('' === $value) {
            if (null !== $row) {
                $this->em->remove($row);
            }
        } else {
            $nonce = random_bytes(\SODIUM_CRYPTO_SECRETBOX_NONCEBYTES);
            $cipher = base64_encode($nonce.sodium_crypto_secretbox($value, $nonce, $this->key()));
            null === $row ? $this->em->persist(new SourceKey($name, $cipher)) : $row->replace($cipher);
        }
        $this->em->flush();
    }

    private function key(): string
    {
        return hash_hkdf('sha256', $this->appSecret, \SODIUM_CRYPTO_SECRETBOX_KEYBYTES, 'tresorium-source-keys');
    }
}
