<?php

namespace App\Http\Requests\Garage;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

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
        return [
            'email' => 'courriel',
            'password' => 'mot de passe',
        ];
    }

    /**
     * Seul un compte actif peut se connecter ; le message ne dit pas lequel des deux champs est faux.
     */
    public function authentifier(): void
    {
        $this->verifierLimite();

        $identifiants = [
            'email' => Str::lower($this->string('email')->trim()->value()),
            'password' => $this->string('password')->value(),
            'is_active' => true,
        ];

        if (! Auth::guard('garage')->attempt($identifiants, $this->boolean('remember'))) {
            RateLimiter::hit($this->cleDeLimite(), 15 * 60);

            throw ValidationException::withMessages([
                'email' => __('auth.failed'),
            ]);
        }

        RateLimiter::clear($this->cleDeLimite());
    }

    private function verifierLimite(): void
    {
        if (! RateLimiter::tooManyAttempts($this->cleDeLimite(), self::ESSAIS_MAXIMUM)) {
            return;
        }

        event(new Lockout($this));

        $secondes = RateLimiter::availableIn($this->cleDeLimite());

        throw ValidationException::withMessages([
            'email' => __('auth.throttle', ['minutes' => (int) ceil($secondes / 60)]),
        ]);
    }

    private function cleDeLimite(): string
    {
        // Clé HACHÉE (revue Pat, étape 6, D17) : le cache (en base en production) ne garde ni le courriel ni l'IP en clair.
        return 'garage-connexion|'.hash_hmac('sha256', Str::transliterate(Str::lower($this->string('email')->value()).'|'.$this->ip()), (string) config('app.key'));
    }
}
