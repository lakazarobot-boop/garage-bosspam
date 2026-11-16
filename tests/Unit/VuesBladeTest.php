<?php

namespace Tests\Unit;

use PHPUnit\Framework\TestCase;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;

/**
 * Piège Blade (constaté le 2026-11-16) : une directive collée à une lettre, « compte@if (…) », n'est PAS
 * compilée et s'affiche telle quelle dans la page. Toujours un espace, une balise ou un retour à la ligne avant.
 */
class VuesBladeTest extends TestCase
{
    public function test_aucune_directive_collee_a_un_mot(): void
    {
        $fautes = [];
        $vues = new RecursiveIteratorIterator(new RecursiveDirectoryIterator(dirname(__DIR__, 2).'/resources/views'));

        foreach ($vues as $fichier) {
            if (! str_ends_with($fichier->getFilename(), '.blade.php')) {
                continue;
            }
            foreach (file($fichier->getPathname()) as $numero => $ligne) {
                if (preg_match('/[\p{L}\p{N}_]@(if|elseif|else|endif|foreach|endforeach|forelse|empty|endforelse|unless|endunless|isset|endisset|error|enderror|php|endphp)\b/u', $ligne)) {
                    $fautes[] = $fichier->getFilename().':'.($numero + 1);
                }
            }
        }

        $this->assertSame([], $fautes, 'Directive Blade collée à un mot : '.implode(', ', $fautes));
    }
}
