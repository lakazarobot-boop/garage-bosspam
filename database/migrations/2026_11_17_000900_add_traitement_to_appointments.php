<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Étape 4 (cahier M7) : motif d'un refus ou d'une annulation par le garage, montré au client (et envoyé par
 * courriel à l'étape 6). Jamais recopié dans le journal du rendez-vous, qui ne garde que des noms de champs.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->string('status_reason', 500)->nullable()->after('status');
        });
    }

    public function down(): void
    {
        Schema::table('appointments', function (Blueprint $table) {
            $table->dropColumn('status_reason');
        });
    }
};
