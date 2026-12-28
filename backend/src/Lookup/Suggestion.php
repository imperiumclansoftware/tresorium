<?php

declare(strict_types=1);

namespace App\Lookup;

use App\Enum\ItemKind;
use App\Support\Text;

/** Fiche proposée par une source en ligne ; l'utilisateur la relit avant de l'ajouter. Les longueurs suivent ItemInput. */
final readonly class Suggestion implements \JsonSerializable
{
    /** @param array<string, string|int|bool> $details champs propres à la famille */
    public function __construct(
        public string $source,
        public ItemKind $kind,
        public string $title,
        public string $creators = '',
        public string $publisher = '',
        public ?int $year = null,
        public ?string $barcode = null,
        public string $reference = '',
        public string $seriesName = '',
        public ?int $volume = null,
        public string $description = '',
        public ?string $coverUrl = null,
        public array $details = [],
    ) {
    }

    public function withCover(?string $url): self
    {
        return new self($this->source, $this->kind, $this->title, $this->creators, $this->publisher, $this->year, $this->barcode, $this->reference, $this->seriesName, $this->volume, $this->description, $url, $this->details);
    }

    /** @return array<string, mixed> */
    public function jsonSerialize(): array
    {
        return [
            'source' => $this->source,
            'kind' => $this->kind->value,
            'title' => Text::limit($this->title, 300),
            'creators' => Text::limit($this->creators, 300),
            'publisher' => Text::limit($this->publisher, 150),
            'year' => null !== $this->year && $this->year >= 1000 && $this->year <= 2200 ? $this->year : null,
            'barcode' => $this->barcode,
            'reference' => Text::limit($this->reference, 60),
            'seriesName' => Text::limit($this->seriesName, 200),
            'volume' => $this->volume,
            'description' => Text::limit($this->description, 5000),
            'coverUrl' => $this->coverUrl,
            'details' => $this->details,
        ];
    }

    public static function year(string $text): ?int
    {
        return 1 === preg_match('/\b(1[5-9]\d\d|20\d\d)\b/', $text, $m) ? (int) $m[1] : null;
    }
}
