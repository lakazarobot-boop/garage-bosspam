<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Étape 3 — véhicules, rendez-vous, propositions, journal des rendez-vous, demandes de visiteurs et pièces jointes
 * (modélisation § 2.1). Références publiques VH-, RDV-, DEM-, PJ- ; suppression douce sur véhicules, rendez-vous et
 * pièces jointes (corbeille de 30 jours, cahier § 7.1). Les copies au moment de la réservation (prix, type de prix,
 * battement, taux de taxes, frais de déplacement) figent l'estimation du rendez-vous (modélisation § 2.3).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('vehicles', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 12)->unique(); // VH-XXXXXX
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->string('make', 60);
            $table->string('model', 60);
            $table->unsignedSmallInteger('year')->nullable();
            $table->string('plate', 10)->nullable()->index();
            $table->string('vin', 17)->nullable();
            $table->unsignedInteger('mileage')->nullable(); // obligatoire dans les formulaires ; vide après conversion d'une demande
            $table->date('oil_last_change_date')->nullable();
            $table->unsignedInteger('oil_last_change_km')->nullable();
            $table->unsignedInteger('oil_interval_km')->default(8000);
            $table->unsignedTinyInteger('oil_interval_months')->default(6);
            $table->boolean('oil_reminders_enabled')->default(false);
            $table->string('tire_size', 20)->nullable();
            $table->string('tire_season', 20)->nullable(); // ete | hiver | quatre_saisons
            $table->boolean('tires_on_rims')->nullable();
            $table->text('notes')->nullable();
            $table->timestamps();
            $table->softDeletes();
        });

        Schema::create('appointments', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 12)->unique(); // RDV-XXXXXX
            $table->foreignId('client_id')->constrained()->cascadeOnDelete();
            $table->foreignId('vehicle_id')->nullable()->constrained()->nullOnDelete();
            $table->foreignId('service_id')->constrained()->restrictOnDelete();
            $table->string('status', 20)->index(); // App\Enums\StatutRendezVous
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->unsignedSmallInteger('buffer_minutes')->default(0);
            $table->string('address_line', 190);
            $table->string('city', 80);
            $table->string('postal_code', 7);
            $table->string('travel_zone', 20);
            $table->unsignedInteger('travel_fee_cents')->nullable();
            $table->string('price_type', 20);
            $table->unsignedInteger('price_cents')->nullable();
            $table->boolean('price_shown')->default(false);
            $table->json('tax_rates')->nullable();
            $table->text('client_notes')->nullable();
            $table->text('internal_notes')->nullable();
            $table->string('source', 20)->default('client'); // client | garage | demande
            $table->unsignedInteger('mileage_at_service')->nullable();
            $table->string('google_event_id')->nullable();
            $table->timestamps();
            $table->softDeletes();
            $table->index(['starts_at', 'ends_at']);
        });

        Schema::create('appointment_proposals', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_id')->constrained()->cascadeOnDelete();
            $table->foreignId('proposed_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('starts_at');
            $table->dateTime('ends_at');
            $table->text('message')->nullable();
            $table->string('status', 20)->default('en_attente')->index();
            $table->dateTime('responded_at')->nullable();
            $table->timestamps();
        });

        Schema::create('appointment_events', function (Blueprint $table) {
            $table->id();
            $table->foreignId('appointment_id')->constrained()->cascadeOnDelete();
            $table->string('actor_type', 20); // garage | client | systeme
            $table->unsignedBigInteger('actor_id')->nullable();
            $table->string('action', 40);
            $table->string('from_status', 20)->nullable();
            $table->string('to_status', 20)->nullable();
            $table->json('changes')->nullable();
            $table->timestamp('created_at')->useCurrent();
        });

        Schema::create('service_requests', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 12)->unique(); // DEM-XXXXXX
            $table->string('first_name', 60);
            $table->string('last_name', 80);
            $table->string('email', 190);
            $table->string('phone', 30);
            $table->string('city', 80);
            $table->string('postal_code', 7)->nullable();
            $table->string('vehicle_make', 60)->nullable();
            $table->string('vehicle_model', 60)->nullable();
            $table->unsignedSmallInteger('vehicle_year')->nullable();
            $table->foreignId('service_id')->nullable()->constrained()->nullOnDelete();
            $table->string('preferred_period', 30)->nullable();
            $table->text('message')->nullable();
            $table->dateTime('consent_at');
            $table->string('privacy_policy_version', 40);
            $table->string('status', 20)->default('nouvelle')->index(); // nouvelle | convertie | refusee | archivee
            $table->foreignId('client_id')->nullable()->constrained()->nullOnDelete();
            $table->string('refusal_reason', 500)->nullable();
            $table->foreignId('handled_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->dateTime('handled_at')->nullable();
            $table->dateTime('last_exchange_at')->index(); // conservation : 24 mois après le dernier échange
            $table->timestamps();
        });

        Schema::create('attachments', function (Blueprint $table) {
            $table->id();
            $table->string('ref', 12)->unique(); // PJ-XXXXXX
            $table->string('attachable_type', 30);
            $table->unsignedBigInteger('attachable_id');
            $table->string('path'); // disque privé, jamais dans public/
            $table->string('original_name', 190);
            $table->string('mime', 60);
            $table->unsignedInteger('size');
            $table->timestamps();
            $table->softDeletes();
            $table->index(['attachable_type', 'attachable_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attachments');
        Schema::dropIfExists('service_requests');
        Schema::dropIfExists('appointment_events');
        Schema::dropIfExists('appointment_proposals');
        Schema::dropIfExists('appointments');
        Schema::dropIfExists('vehicles');
    }
};
