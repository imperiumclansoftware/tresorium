<?php

declare(strict_types=1);

namespace App\Support;

use Symfony\Component\Serializer\Exception\ExceptionInterface as SerializerException;
use Symfony\Component\Serializer\Normalizer\AbstractObjectNormalizer;
use Symfony\Component\Serializer\Normalizer\DenormalizerInterface;
use Symfony\Component\Serializer\Normalizer\NormalizerInterface;
use Symfony\Component\Validator\Validator\ValidatorInterface;

/**
 * Transforme un tableau reçu en DTO typé, le valide, puis le renvoie sous forme normalisée pour le stockage JSON.
 * Seuls les champs déclarés dans le DTO sont conservés : rien d'inattendu n'est stocké.
 */
final readonly class PayloadMapper
{
    public function __construct(
        private DenormalizerInterface&NormalizerInterface $serializer,
        private ValidatorInterface $validator,
    ) {
    }

    /**
     * @template T of object
     *
     * @param class-string<T> $class
     *
     * @return T
     */
    public function toObject(mixed $payload, string $class): object
    {
        if (!\is_array($payload)) {
            throw new InvalidPayload('Contenu attendu : un objet JSON.');
        }
        try {
            $object = $this->serializer->denormalize($payload, $class, 'json', [AbstractObjectNormalizer::DISABLE_TYPE_ENFORCEMENT => false]);
        } catch (SerializerException $e) {
            throw new InvalidPayload('Données invalides : un champ a un type inattendu.', 0, $e);
        }
        \assert($object instanceof $class);
        $violations = $this->validator->validate($object);
        if (\count($violations) > 0) {
            $first = $violations->get(0);
            $path = $first->getPropertyPath();

            throw new InvalidPayload(('' === $path ? '' : $path.' : ').$first->getMessage());
        }

        return $object;
    }

    /**
     * @param class-string $class
     *
     * @return array<string, mixed>
     */
    public function clean(mixed $payload, string $class): array
    {
        $data = $this->serializer->normalize($this->toObject($payload, $class), 'json');
        if (!\is_array($data)) {
            throw new \LogicException(\sprintf('%s ne se normalise pas en objet JSON.', $class));
        }

        // Un DTO se normalise toujours en propriétés nommées : la boucle ne retire rien, elle le garantit.
        $clean = [];
        foreach ($data as $key => $value) {
            if (\is_string($key)) {
                $clean[$key] = $value;
            }
        }

        return $clean;
    }
}
