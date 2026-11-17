<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Étape 6 (cahier M12, § 7.1 ; modélisation § 2.5 et § 7) : avis (cloche et courriels), rappels, demande de
 * suppression (Loi 25), preuve du consentement aux rappels de vidange (LCAP), passages de la conservation et
 * compteurs agrégés gardés après destruction (jamais de donnée personnelle).
 */
return new class extends Migration
{
    public function up(): void
    {
        // Cloche : table standard des notifications de Laravel (personnel et clients).
        Schema::create('notifications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->string('type');
            $table->morphs('notifiable');
            $table->text('data');
            $table->timestamp('read_at')->nullable();
            $table->timestamps();
        });

        Schema::table('users', function (Blueprint $table) {
            // « Garage » = le propriétaire et les employés qui ont le droit concerné ET n'ont pas coupé les courriels (§ 7).
            $table->boolean('notify_by_email')->default(true)->after('is_active');
        });

        Schema::table('clients', function (Blueprint $table) {
            $table->timestamp('deletion_requested_at')->nullable()->after('retention_notice_sent_at');
        });

        Schema::table('appointments', function (Blueprint $table) {
            $table->timestamp('reminder_sent_at')->nullable()->after('mileage_at_service');
        });

        Schema::table('vehicles', function (Blueprint $table) {
            $table->timestamp('oil_reminders_consented_at')->nullable()->after('oil_reminders_enabled');
            $table->timestamp('oil_reminder_sent_at')->nullable()->after('oil_reminders_consented_at');
        });

        Schema::create('retention_runs', function (Blueprint $table) {
            $table->id();
            $table->string('task', 40); // confidentialite:aviser | confidentialite:purger
            $table->json('counts');     // nombres seulement, par catégorie
            $table->json('errors')->nullable(); // messages sans donnée personnelle
            $table->timestamp('started_at');
            $table->timestamp('finished_at')->nullable();
        });

        Schema::create('monthly_stats', function (Blueprint $table) {
            $table->id();
            $table->date('month');               // premier jour du mois
            $table->string('service_name', 120); // le nom, pas la clé : le service peut changer
            $table->string('status', 20);
            $table->unsignedInteger('count')->default(0);
            $table->unique(['month', 'service_name', 'status']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('monthly_stats');
        Schema::dropIfExists('retention_runs');
        Schema::table('vehicles', fn (Blueprint $table) => $table->dropColumn(['oil_reminders_consented_at', 'oil_reminder_sent_at']));
        Schema::table('appointments', fn (Blueprint $table) => $table->dropColumn('reminder_sent_at'));
        Schema::table('clients', fn (Blueprint $table) => $table->dropColumn('deletion_requested_at'));
        Schema::table('users', fn (Blueprint $table) => $table->dropColumn('notify_by_email'));
        Schema::dropIfExists('notifications');
    }
};
