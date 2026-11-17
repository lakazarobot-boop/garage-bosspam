<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Services du garage (cahier M9, modélisation § 2.1).
 *
 * Les cinq services de départ (D20) font partie du produit, pas de la démo : ils arrivent avec la table,
 * SANS prix affiché et avec une durée provisoire, à régler par le garage dans le tableau de bord.
 * Diagnostic en confirmation manuelle, comme en juin (RAPPORT-CONFIRMATION-MANUELLE).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('services', function (Blueprint $table) {
            $table->id();
            $table->string('slug', 90)->unique(); // clé des adresses, fixée à la création
            $table->string('name', 80)->unique();
            $table->text('description')->nullable();
            $table->unsignedSmallInteger('duration_minutes');
            $table->unsignedSmallInteger('buffer_minutes')->default(30); // route vers le client suivant
            $table->string('price_type', 20)->default('sur_soumission'); // App\Enums\TypePrix
            $table->unsignedInteger('price_cents')->nullable();
            $table->boolean('show_price')->default(false);
            $table->string('approval_mode', 10)->default('auto'); // App\Enums\ModeConfirmation
            $table->boolean('is_active')->default(true);
            $table->date('suspended_until')->nullable(); // dernier jour de la suspension, inclus
            $table->string('suspension_message', 160)->nullable();
            $table->unsignedSmallInteger('sort_order')->default(0);
            $table->timestamps();
        });

        $maintenant = now();
        $depart = [
            ['mecanique-automobile', 'Mécanique automobile', 'Réparations mécaniques et électriques courantes, faites chez vous.', 120, 'auto'],
            ['changement-d-huile', 'Changement d\'huile', 'Vidange de l\'huile moteur et remplacement du filtre.', 60, 'auto'],
            ['changement-de-pneus', 'Changement de pneus', 'Pose de vos pneus d\'été ou d\'hiver.', 60, 'auto'],
            ['changement-de-freins', 'Changement de freins', 'Plaquettes, disques et vérification du freinage.', 90, 'auto'],
            ['diagnostic', 'Diagnostic', 'Recherche de la cause d\'un voyant, d\'un bruit ou d\'une panne.', 60, 'manuelle'],
        ];

        DB::table('services')->insert(array_map(fn (array $s, int $rang) => [
            'slug' => $s[0],
            'name' => $s[1],
            'description' => $s[2],
            'duration_minutes' => $s[3],
            'buffer_minutes' => 30,
            'price_type' => 'sur_soumission',
            'price_cents' => null,
            'show_price' => false,
            'approval_mode' => $s[4],
            'is_active' => true,
            'sort_order' => $rang + 1,
            'created_at' => $maintenant,
            'updated_at' => $maintenant,
        ], $depart, array_keys($depart)));
    }

    public function down(): void
    {
        Schema::dropIfExists('services');
    }
};
