<?php

namespace Tests\Unit;

use App\Support\CodeAcces;
use Tests\TestCase;

/** Modélisation § 4.4 : format, saisie tolérante, empreinte. */
class CodeAccesTest extends TestCase
{
    public function test_le_code_suit_le_format_bp_xxxx_xxxx(): void
    {
        for ($i = 0; $i < 200; $i++) {
            $this->assertMatchesRegularExpression('/^BP-[0-9A-HJKMNP-TV-Z]{4}-[0-9A-HJKMNP-TV-Z]{4}$/', CodeAcces::generer());
        }
    }

    public function test_la_saisie_est_toleree(): void
    {
        $this->assertSame('7K2M9QXA', CodeAcces::normaliser('BP-7K2M-9QXA'));
        $this->assertSame('7K2M9QXA', CodeAcces::normaliser('bp 7k2m 9qxa'));
        $this->assertSame('7K2M9QXA', CodeAcces::normaliser('  7k2m-9qxa '));
        $this->assertSame('7K2M9QXA', CodeAcces::normaliser('BP7K2M9QXA'));
        // O lu comme 0, I et L lus comme 1 (Crockford)
        $this->assertSame('0K2M91X1', CodeAcces::normaliser('BP-OK2M-9IXL'));
        // un code qui commence lui-même par BP, tapé sans préfixe
        $this->assertSame('BP2M9QXA', CodeAcces::normaliser('BP2M-9QXA'));
    }

    public function test_une_saisie_impossible_est_refusee(): void
    {
        foreach ([null, '', 'BP-7K2M', 'BP-7K2M-9QXA-1', 'BP-7K2M-9QXU', '12345678901', 'BP-7K2M-9QX!'] as $saisie) {
            $this->assertNull(CodeAcces::normaliser($saisie), (string) $saisie);
        }
    }

    public function test_l_empreinte_est_stable_et_ne_contient_pas_le_code(): void
    {
        $empreinte = CodeAcces::empreinte('7K2M9QXA');

        $this->assertSame($empreinte, CodeAcces::empreinte('7K2M9QXA'));
        $this->assertNotSame($empreinte, CodeAcces::empreinte('7K2M9QXB'));
        $this->assertSame(64, strlen($empreinte));
        $this->assertStringNotContainsString('7K2M9QXA', $empreinte);
    }
}
