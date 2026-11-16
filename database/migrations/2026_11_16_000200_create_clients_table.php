<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Clients du garage (garde « client »). Modélisation § 2.1 (CLIENTS), v1.2.
| - courriel obligatoire et unique (D23) ;
| - code d'activation : empreinte HMAC pour le retrouver + copie chiffrée pour le réafficher,
|   les deux effacées à l'activation (D4, D16, modélisation § 4.4) ;
| - mot de passe vide tant que le compte n'est pas activé ;
| - activité suivie pour la conservation (cahier § 7.1, modélisation § 2.5).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('clients', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 12)->unique(); // CL-XXXXXX
            $table->string('first_name');
            $table->string('last_name');
            $table->string('email')->unique();
            $table->string('phone', 30)->nullable();
            $table->string('address_line')->nullable();
            $table->string('city', 100)->nullable();
            $table->string('postal_code', 7)->nullable();
            $table->string('contact_preference', 20)->default('courriel'); // courriel | telephone
            $table->text('internal_notes')->nullable(); // jamais visible du client
            $table->string('status', 20)->default('invite'); // App\Enums\StatutClient
            $table->string('access_code_hash', 64)->nullable()->unique();
            $table->text('access_code_encrypted')->nullable();
            $table->timestamp('access_code_generated_at')->nullable();
            $table->timestamp('activated_at')->nullable();
            $table->string('password')->nullable();
            $table->timestamp('privacy_consent_at')->nullable();
            $table->string('privacy_policy_version', 20)->nullable();
            $table->string('source', 20)->default('garage'); // garage | demande
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('last_login_at')->nullable();
            $table->timestamp('last_activity_at')->nullable();
            $table->timestamp('retention_notice_sent_at')->nullable();
            $table->rememberToken();
            $table->timestamps();
            $table->softDeletes();

            $table->index('last_activity_at');
        });

        Schema::create('client_password_reset_tokens', function (Blueprint $table) {
            $table->string('email')->primary();
            $table->string('token');
            $table->timestamp('created_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('client_password_reset_tokens');
        Schema::dropIfExists('clients');
    }
};
