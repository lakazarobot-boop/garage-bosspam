<?php

use App\Http\Middleware\CompteClientActif;
use App\Http\Middleware\CompteGarageActif;
use App\Http\Middleware\ProtectionDemo;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware): void {
        // Liens des courriels (mot de passe oublié, invitation) : seul le nom de domaine d'APP_URL est accepté,
        // sinon un en-tête Host forgé fabriquerait des liens vers le site d'un attaquant (revue Pat, 2026-11-16).
        $middleware->trustHosts();

        // Démo (test.afskills.com) : mot de passe commun et « noindex » sur tout le site, si DEMO_ACCES_MOT_DE_PASSE est réglé.
        $middleware->prepend(ProtectionDemo::class);

        $middleware->alias([
            'garage.actif' => CompteGarageActif::class,
            'client.actif' => CompteClientActif::class,
        ]);

        // Deux portes : un visiteur non connecté est renvoyé vers la bonne page de connexion.
        $middleware->redirectGuestsTo(
            fn (Request $request) => $request->is('garage', 'garage/*')
                ? route('garage.connexion')
                : route('client.connexion'),
        );

        // Une personne déjà connectée qui revient sur une page de connexion va vers son espace.
        $middleware->redirectUsersTo(
            fn (Request $request) => $request->is('garage', 'garage/*')
                ? route('garage.tableau-de-bord')
                : route('client.espace'),
        );
    })
    ->withExceptions(function (Exceptions $exceptions): void {
        $exceptions->shouldRenderJsonWhen(
            fn (Request $request) => $request->is('api/*') || $request->expectsJson(),
        );
    })->create();
