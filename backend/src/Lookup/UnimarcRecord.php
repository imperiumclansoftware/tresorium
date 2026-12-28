<?php

declare(strict_types=1);

namespace App\Lookup;

/** Lecture d'une notice UNIMARC : champs → sous-champs → valeurs. */
final readonly class UnimarcRecord
{
    /** @var array<string, list<array<array-key, list<string>>>> */
    private array $fields;
    private string $leader;

    public function __construct(\DOMElement $record)
    {
        $fields = [];
        $leader = '';
        foreach ($record->childNodes as $node) {
            if (!$node instanceof \DOMElement) {
                continue;
            }
            if ('leader' === $node->localName) {
                $leader = (string) $node->textContent;
            }
            if ('datafield' !== $node->localName) {
                continue;
            }
            $field = [];
            foreach ($node->childNodes as $sub) {
                if ($sub instanceof \DOMElement) {
                    // Caractères de contrôle C1 : marques de tri de la BnF (« Le » ignoré au classement).
                    $field[$sub->getAttribute('code')][] = trim((string) preg_replace('/[\x{80}-\x{9f}]/u', '', (string) $sub->textContent));
                }
            }
            $fields[$node->getAttribute('tag')][] = $field;
        }
        $this->fields = $fields;
        $this->leader = $leader;
    }

    /** Type de document : a = texte, g = vidéo, j = musique, l = électronique. */
    public function type(): string
    {
        return substr($this->leader, 6, 1);
    }

    /** @return list<array<array-key, list<string>>> */
    public function fields(string $tag): array
    {
        return $this->fields[$tag] ?? [];
    }

    /** @return list<string> */
    public function all(string $tag, string $code): array
    {
        return array_merge(...array_map(static fn (array $f): array => $f[$code] ?? [], $this->fields($tag)));
    }

    public function first(string $tag, string $code): string
    {
        return $this->all($tag, $code)[0] ?? '';
    }
}
