<?php

namespace Tests\Unit;

use App\Support\ReferencePublique;
use PHPUnit\Framework\TestCase;

class ReferencePubliqueTest extends TestCase
{
    public function test_le_format_suit_l_alphabet_de_crockford(): void
    {
        for ($i = 0; $i < 200; $i++) {
            $this->assertMatchesRegularExpression('/^CL-[0-9A-HJKMNP-TV-Z]{6}$/', ReferencePublique::generer('CL'));
        }
    }
}
