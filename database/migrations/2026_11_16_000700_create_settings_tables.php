<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Réglages du garage (cahier M10, modélisation § 2.2) :
 * - `settings` : clé → valeur JSON. Seules les valeurs CHANGÉES par le garage y sont écrites ; une clé
 *   absente vaut sa valeur par défaut (App\Support\Reglages::DEFINITIONS).
 * - `working_hours` : plages d'ouverture. Aucune ligne pour un jour = jour fermé. Deux lignes = pause.
 * - `blocked_periods` : vacances, journée pleine… (fin EXCLUE : une journée entière va de 0 h à 0 h le lendemain).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('settings', function (Blueprint $table) {
            $table->string('key', 80)->primary();
            $table->json('value')->nullable();
            $table->timestamp('updated_at')->nullable();
        });

        Schema::create('working_hours', function (Blueprint $table) {
            $table->id();
            $table->unsignedTinyInteger('day_of_week')->index(); // 1 = lundi … 7 = dimanche (ISO)
            $table->time('opens_at');
            $table->time('closes_at');
            $table->timestamps();
        });

        Schema::create('blocked_periods', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 12)->unique(); // FER-XXXXXX
            $table->dateTime('starts_at');
            $table->dateTime('ends_at'); // exclue
            $table->string('reason', 120);
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();
            $table->index(['starts_at', 'ends_at']);
        });

        // Heures PROVISOIRES (D20) : lundi fermé comme en juin, 8 h – 18 h comme en juin, dimanche fermé
        // faute de source. Le garage saisit ses vraies heures ; tant qu'il ne l'a pas fait, le tableau de
        // bord et la page des heures le lui rappellent (réglage `heures.confirmees_le`).
        $maintenant = now();
        DB::table('working_hours')->insert(array_map(fn (int $jour) => [
            'day_of_week' => $jour,
            'opens_at' => '08:00:00',
            'closes_at' => '18:00:00',
            'created_at' => $maintenant,
            'updated_at' => $maintenant,
        ], [2, 3, 4, 5, 6]));
    }

    public function down(): void
    {
        Schema::dropIfExists('blocked_periods');
        Schema::dropIfExists('working_hours');
        Schema::dropIfExists('settings');
    }
};
