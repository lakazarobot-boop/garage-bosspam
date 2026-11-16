<?php

use App\Models\Client;
use App\Models\User;

/*
| Deux portes d'entrée séparées (modélisation § 1) :
|  - « garage » : le personnel du garage (propriétaire et employés), table `users` ;
|  - « client » : les clients du garage, table `clients`.
| Un client connecté n'a aucune route du garage à sa portée, et inversement.
*/

return [

    'defaults' => [
        'guard' => env('AUTH_GUARD', 'garage'),
        'passwords' => env('AUTH_PASSWORD_BROKER', 'users'),
    ],

    'guards' => [
        'garage' => [
            'driver' => 'session',
            'provider' => 'users',
        ],
        'client' => [
            'driver' => 'session',
            'provider' => 'clients',
        ],
    ],

    'providers' => [
        'users' => [
            'driver' => 'eloquent',
            'model' => User::class,
        ],
        'clients' => [
            'driver' => 'eloquent',
            'model' => Client::class,
        ],
    ],

    'passwords' => [
        'users' => [
            'provider' => 'users',
            'table' => 'password_reset_tokens',
            'expire' => 60,
            'throttle' => 60,
        ],
        'clients' => [
            'provider' => 'clients',
            'table' => 'client_password_reset_tokens',
            'expire' => 60,
            'throttle' => 60,
        ],

        // Invitation d'un employé (cahier M11) : table à part, 7 jours, ne vaut pas « mot de passe oublié ».
        'invitations' => [
            'provider' => 'users',
            'table' => 'user_invitation_tokens',
            'expire' => 60 * 24 * 7,
            'throttle' => 0,
        ],
    ],

    'password_timeout' => env('AUTH_PASSWORD_TIMEOUT', 10800),

];
