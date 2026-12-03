<?php

namespace Tests\Unit;

use App\Services\PicNameNormalizer;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class PicNameNormalizerTest extends TestCase
{
    #[DataProvider('names')]
    public function test_normalize(string $input, string $expected): void
    {
        $normalizer = new PicNameNormalizer;

        $this->assertSame($expected, $normalizer->normalize($input));
    }

    public static function names(): array
    {
        return [
            'sapaan zr' => ['Zr. Dian Mahdiani', 'dian mahdiani'],
            'gelar setelah koma' => ['DIAN MAHDIANI, S.Kep., Ners', 'dian mahdiani'],
            'sapaan ibu' => ['Ibu Irene', 'irene'],
            'sapaan bapak' => ['Bapak Angky', 'angky'],
            'sapaan bpk' => ['Bpk Regawa Parrikesit', 'regawa parrikesit'],
            'dua nama dengan slash' => ['Umar / Anshar IT', 'umar anshar it'],
            'dua nama tanpa spasi slash' => ['Umar/Anshar IT', 'umar anshar it'],
            'tanda hubung' => ['Zr. Sri-Yuliani', 'sri yuliani'],
            'apostrophe' => ["O'Brien", 'o brien'],
            'gelar dokter' => ['dr. Ahmad, Sp.PD', 'ahmad'],
            'sapaan berulang' => ['Zr. Dr. Dian', 'dian'],
            'strip bukan user' => ['-', ''],
            'kosong' => ['   ', ''],
        ];
    }
}
