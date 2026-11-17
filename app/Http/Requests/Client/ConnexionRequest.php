<?php

namespace App\Http\Requests\Client;

use App\Enums\StatutClient;
use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/** Connexion du client par courriel + mot de passe (cahier M4) : comptes actifs seulement, 5 essais par 15 minutes. */
class ConnexionRequest extends FormRequest
{
    public const ESSAIS_MAXIMUM = 5;

    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /** @return array<string, string> */
    public function attributes(): array
    {
        return ['email' => 'courriel', 'password' => 'mot de passe'];
    }

    public function authentifier(): void
    {
        $this->verifierLimite();

        $identifiants = [
            'email' => Str::lower($this->string('email')->trim()->value()),
            'password' => $this->string('password')->value(),
            'status' => StatutClient::Actif->value,
        ];

        if (! Auth::guard('client')->attempt($identifiants, $this->boolean('remember'))) {
            RateLimiter::hit($this->cleDeLimite(), 15 * 60);

            throw ValidationException::withMessages(['email' => __('auth.failed')]);
        }

        RateLimiter::clear($this->cleDeLimite());
    }

    private function verifierLimite(): void
    {
        if (! RateLimiter::tooManyAttempts($this->cleDeLimite(), self::ESSAIS_MAXIMUM)) {
            return;
        }

        event(new Lockout($this));

        throw ValidationException::withMessages([
            'email' => __('auth.throttle', ['minutes' => (int) ceil(RateLimiter::availableIn($this->cleDeLimite()) / 60)]),
        ]);
    }

    private function cleDeLimite(): string
    {
        // Clé HACHÉE (revue Pat, étape 6, D17) : le cache (en base en production) ne garde ni le courriel ni l'IP en clair.
        return 'client-connexion|'.hash_hmac('sha256', Str::transliterate(Str::lower($this->string('email')->value()).'|'.$this->ip()), (string) config('app.key'));
    }
}
