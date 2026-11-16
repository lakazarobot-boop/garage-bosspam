<?php

namespace App\Models;

use App\Enums\StatutClient;
use App\Models\Concerns\AReferencePublique;
use Database\Factories\ClientFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\SoftDeletes;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

/**
 * Client du garage (garde « client »). Compte ouvert par le garage seulement (D19),
 * activé par le client avec son code unique (D4, D16).
 */
#[Fillable([
    'first_name', 'last_name', 'email', 'phone', 'address_line', 'city', 'postal_code',
    'contact_preference', 'internal_notes', 'status', 'source', 'created_by_user_id',
])]
#[Hidden(['password', 'remember_token', 'access_code_hash', 'access_code_encrypted', 'internal_notes'])]
class Client extends Authenticatable
{
    /** @use HasFactory<ClientFactory> */
    use AReferencePublique, HasFactory, Notifiable, SoftDeletes;

    protected const PREFIXE_REFERENCE = 'CL';

    protected function casts(): array
    {
        return [
            'password' => 'hashed',
            'status' => StatutClient::class,
            'access_code_generated_at' => 'datetime',
            'activated_at' => 'datetime',
            'privacy_consent_at' => 'datetime',
            'last_login_at' => 'datetime',
            'last_activity_at' => 'datetime',
            'retention_notice_sent_at' => 'datetime',
        ];
    }

    public function nomComplet(): string
    {
        return trim($this->first_name.' '.$this->last_name);
    }

    public function estActif(): bool
    {
        return $this->status === StatutClient::Actif;
    }
}
