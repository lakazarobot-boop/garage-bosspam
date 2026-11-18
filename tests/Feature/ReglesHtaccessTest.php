<?php

namespace Tests\Feature;

use Tests\TestCase;

/**
 * Règles des deux .htaccess (2026-11-18). Sur test.afskills.com (LiteSpeed, racine du site = dossier de
 * l'application), « /connexion/ » redirigeait vers « /public/connexion » : la règle « barre oblique finale » de
 * Laravel lisait REQUEST_URI APRÈS la réécriture vers public/. Elles se vérifient sur un vrai serveur (banc Apache
 * et site en ligne) ; ce test empêche seulement de remettre sans le savoir les règles d'origine de Laravel.
 */
class ReglesHtaccessTest extends TestCase
{
    public function test_la_barre_oblique_finale_se_lit_dans_la_requete_d_origine(): void
    {
        $public = file_get_contents(public_path('.htaccess'));

        $this->assertStringNotContainsString('RewriteCond %{REQUEST_URI} (.+)/$', $public);
        $this->assertStringContainsString('RewriteCond %{THE_REQUEST} ^[A-Z]+\s(/[^/\\\\?\s][^?\s]*?)/+(\?\S*)?\s', $public);
        $this->assertStringContainsString('RewriteRule ^ %1 [L,R=301,NE]', $public);
        // « /public/… » tapé dans l'adresse : la même page sans /public/.
        $this->assertStringContainsString('RewriteCond %{THE_REQUEST} ^[A-Z]+\s/public(?:/+([^/\\\\?\s][^?\s]*)?)?[?\s] [NC]', $public);
    }

    public function test_la_racine_n_ajoute_plus_de_barre_oblique_aux_dossiers(): void
    {
        $racine = file_get_contents(base_path('.htaccess'));

        $this->assertStringContainsString('DirectorySlash Off', $racine);
        $this->assertStringContainsString('RewriteOptions AllowNoSlash', $racine);
        $this->assertStringContainsString('RewriteRule ^(?!public(?:/|$)). public/index.php [L]', $racine);
        // « /images », « /build » (dossiers de public/) : à l'application, sinon LiteSpeed affiche « /public/images/ ».
        $this->assertStringContainsString("RewriteCond %{DOCUMENT_ROOT}/public/\$1 -d\n    RewriteRule ^(.+?)/?\$ public/index.php [L]", $racine);
    }

    /**
     * Le motif de redirection ne doit jamais produire « //autre-site » ni « /\autre-site » (redirection ouverte).
     */
    public function test_la_redirection_ne_sort_jamais_du_site(): void
    {
        $motif = '#^[A-Z]+\s(/[^/\\\\?\s][^?\s]*?)/+(\?\S*)?\s#';

        $cible = fn (string $ligne) => preg_match($motif, $ligne, $m) ? $m[1] : null;

        $this->assertSame('/connexion', $cible('GET /connexion/ HTTP/2.0'));
        $this->assertSame('/garage/connexion', $cible('GET /garage/connexion//?a=1 HTTP/1.1'));
        $this->assertNull($cible('GET / HTTP/2.0'));
        $this->assertNull($cible('GET //evil.com/ HTTP/1.1'));
        $this->assertNull($cible('GET /\\evil.com/ HTTP/1.1'));
    }
}
