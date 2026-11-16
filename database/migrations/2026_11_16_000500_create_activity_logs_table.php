<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/*
| Journal d'activité (cahier M11, modélisation § 2.1 ACTIVITY_LOGS) : qui a fait quoi, et quand.
| - `user_id` nul = action du client lui-même (activation) ou du système ;
| - `subject_type` = alias court (« client », « user »), jamais un nom de classe ;
| - `details` : références et NOMS DE CHAMPS modifiés, jamais leurs valeurs (Loi 25 : le journal ne
|   doit pas devenir une copie des renseignements personnels).
| Gardé 12 mois (cahier § 7.1), purge automatique à l'étape 6.
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('activity_logs', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->nullable()->constrained()->nullOnDelete();
            $table->string('action', 60)->index();
            $table->string('subject_type', 30)->nullable();
            $table->unsignedBigInteger('subject_id')->nullable();
            $table->json('details')->nullable();
            $table->timestamp('created_at')->useCurrent()->index();

            $table->index(['subject_type', 'subject_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('activity_logs');
    }
};
