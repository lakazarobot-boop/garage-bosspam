<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Revue Pat, étape 6 :
 * - D12 (LCAP) : retirer le consentement aux rappels de vidange GARDE sa date (preuve) et ajoute la date du retrait ;
 * - D15 (Loi 25) : la version de la politique dont chaque client a été avisé par courriel (commande
 *   `confidentialite:annoncer-changement`), pour ne jamais l'aviser deux fois du même changement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vehicles', function (Blueprint $table) {
            $table->timestamp('oil_reminders_withdrawn_at')->nullable()->after('oil_reminders_consented_at');
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->string('policy_notified_version', 40)->nullable()->after('privacy_policy_version');
        });
    }

    public function down(): void
    {
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn('policy_notified_version'));
        Schema::table('vehicles', fn (Blueprint $table) => $table->dropColumn('oil_reminders_withdrawn_at'));
    }
};
