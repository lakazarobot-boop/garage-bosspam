<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Jetons d'invitation des employés (cahier M11). Table À PART de `password_reset_tokens` :
| un jeton d'invitation vit 7 jours, un jeton de mot de passe oublié 60 minutes, et l'un ne doit
| jamais pouvoir servir à la place de l'autre. Jeton haché, comme pour les mots de passe oubliés.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('user_invitation_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('user_invitation_tokens');
    }
};
