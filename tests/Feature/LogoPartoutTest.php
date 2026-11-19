<?php

namespace Tests\Feature;

use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

/**
 * Le logo du garage, sans son fond noir, à chaque endroit (D31, 2026-11-18/19) : bleu exact sur les fonds clairs,
 * bleu éclairci sur le pied de page sombre ; l'image d'origine à fond noir n'est plus affichée nulle part. Et l'icône
 * d'onglet est celle du garage (avant : le triangle de l'ancien projet Next.js).
 */
class LogoPartoutTest extends TestCase
{
    use RefreshDatabase;

    public function test_les_pages_publiques_ont_le_logo_sans_fond_en_haut_et_en_bas(): void
    {
        foreach (['/', '/demande', '/confidentialite', '/connexion'] as $page) {
            $this->get($page)->assertOk()
                ->assertSee('images/logo-bosspam-detoure.webp', false)
                ->assertSee('images/logo-bosspam-sombre.webp', false)
                ->assertDontSee('images/logo-bosspam.webp', false)
                ->assertSee('<link rel="icon" href="'.asset('favicon.ico').'">', false)
                ->assertSee('<link rel="apple-touch-icon" href="'.asset('apple-touch-icon.png').'">', false);
        }
    }

    public function test_la_connexion_du_garage_et_la_page_d_erreur_aussi(): void
    {
        $this->get('/garage/connexion')->assertOk()->assertSee('images/logo-bosspam-detoure.webp', false)->assertDontSee('images/logo-bosspam.webp', false);
        $this->get('/page-qui-n-existe-pas')->assertNotFound()
            ->assertSee('images/logo-bosspam-detoure.webp', false)
            ->assertSee('<link rel="apple-touch-icon" href="'.asset('apple-touch-icon.png').'">', false);
    }

    public function test_les_images_existent_et_ont_un_fond_transparent(): void
    {
        foreach (['images/logo-bosspam-detoure.webp', 'images/logo-bosspam-sombre.webp'] as $image) {
            $this->assertFileExists(public_path($image));
            $gd = imagecreatefromwebp(public_path($image));
            $this->assertSame(127, imagecolorsforindex($gd, imagecolorat($gd, 0, 0))['alpha'], "$image : le coin doit être transparent");
        }
        $this->assertFileExists(public_path('apple-touch-icon.png'));
        $this->assertFileExists(public_path('favicon.ico'));
    }
}
