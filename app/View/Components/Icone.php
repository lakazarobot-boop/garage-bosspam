<?php

namespace App\View\Components;

use Illuminate\Contracts\View\View;
use Illuminate\View\Component;
use InvalidArgumentException;

/**
 * Icône Lucide insérée dans la page : <x-icone nom="wrench" class="size-5" />.
 * Décorative par défaut (aria-hidden) ; passer `titre` pour une icône qui porte seule un sens.
 */
class Icone extends Component
{
    /** @var array<string, string> */
    private static array $cache = [];

    public function __construct(public string $nom, public ?string $titre = null) {}

    public function corps(): string
    {
        if (! isset(self::$cache[$this->nom])) {
            $chemin = resource_path('icons/'.$this->nom.'.svg');

            if (! is_file($chemin)) {
                throw new InvalidArgumentException("Icône inconnue : {$this->nom} (voir scripts/copier-icones.mjs).");
            }

            $svg = (string) file_get_contents($chemin);
            preg_match('/<svg[^>]*>(.*)<\/svg>/s', $svg, $correspondance);
            self::$cache[$this->nom] = trim($correspondance[1] ?? '');
        }

        return self::$cache[$this->nom];
    }

    public function render(): View
    {
        return view('components.icone');
    }
}
