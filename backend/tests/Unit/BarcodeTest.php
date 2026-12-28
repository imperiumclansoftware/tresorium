<?php

declare(strict_types=1);

namespace App\Tests\Unit;

use App\Support\Barcode;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

final class BarcodeTest extends TestCase
{
    #[DataProvider('codes')]
    public function testNormalize(string $raw, ?string $expected): void
    {
        self::assertSame($expected, Barcode::normalize($raw));
    }

    /** @return iterable<string, array{string, ?string}> */
    public static function codes(): iterable
    {
        yield 'ISBN-13 avec tirets' => ['978-2-01-210133-3', '9782012101333'];
        yield 'ISBN-10 avec X' => ['2-01-210133-X', '9782012101333'];
        yield 'UPC-A' => ['045496512415', '0045496512415'];
        yield 'EAN-8' => ['96385074', '96385074'];
        yield 'clé fausse' => ['9782012101334', null];
        yield 'numéro de set LEGO' => ['75192', null];
        yield 'texte' => ['Astérix', null];
    }
}
