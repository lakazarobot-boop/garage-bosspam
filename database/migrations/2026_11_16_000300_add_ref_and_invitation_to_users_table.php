<?php

use App\Support\ReferencePublique;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/*
| Étape 1 (cahier M11) : employés invités par courriel.
| - `ref` : référence publique EMP-XXXXXX, seule clé dans les adresses (jamais l'identifiant numérique) ;
| - `invited_at` : invitation envoyée par le propriétaire ;
| - `joined_at` : l'employé a choisi son mot de passe (avant : « invitation envoyée »).
*/
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('ref', 12)->nullable()->unique()->after('id');
            $table->timestamp('invited_at')->nullable()->after('receives_emails');
            $table->timestamp('joined_at')->nullable()->after('invited_at');
        });

        // Comptes déjà là (propriétaire, employé de démonstration) : une référence, et « a rejoint » à sa création.
        foreach (DB::table('users')->whereNull('ref')->pluck('id') as $id) {
            do {
                $ref = ReferencePublique::generer('EMP');
            } while (DB::table('users')->where('ref', $ref)->exists());

            DB::table('users')->where('id', $id)->update(['ref' => $ref]);
        }

        DB::table('users')->whereNull('joined_at')->update(['joined_at' => DB::raw('created_at')]);
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropUnique(['ref']);
            $table->dropColumn(['ref', 'invited_at', 'joined_at']);
        });
    }
};
