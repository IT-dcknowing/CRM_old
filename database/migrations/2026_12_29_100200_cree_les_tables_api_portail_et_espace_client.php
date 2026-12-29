<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Tables techniques du module Tickets : API du Portail Clients, espace client,
 * suivi des e-mails et numerotation des references.
 *
 * api_clients
 *   Applications autorisees a appeler l'API (aujourd'hui : le Portail Clients).
 *   La cle n'est jamais stockee : seulement son prefixe (pour la retrouver et
 *   l'identifier dans l'ecran des cles) et son empreinte sha256. Plusieurs
 *   cles peuvent coexister, ce qui permet d'en changer sans interruption.
 *
 * portal_api_logs
 *   Journal de chaque appel a l'API (paragraphe 11.2). Ni le corps de la
 *   requete ni les pieces jointes ne sont conserves : seulement ce qui sert au
 *   diagnostic, pour limiter les donnees personnelles stockees.
 *
 * client_access_tokens
 *   Liens personnels d'acces a l'espace client (paragraphe 8.4). Seule
 *   l'empreinte sha256 du jeton est stockee ; chaque lien a une date
 *   d'expiration et peut etre revoque.
 *
 * ticket_notifications
 *   Etat de chaque e-mail envoye au client (paragraphe 9.2) : en attente,
 *   envoye, en echec, nouvelle tentative programmee. Un echec n'interrompt
 *   jamais le traitement du ticket ; la commande planifiee relance les envois.
 *
 * ticket_sequences
 *   Compteur annuel des references TCK-AAAA-NNNN. La ligne de l'annee est
 *   verrouillee (SELECT ... FOR UPDATE) pendant l'attribution : deux demandes
 *   simultanees ne peuvent pas recevoir le meme numero.
 *
 * Ces tables sont neuves et vides : leurs cles etrangeres vers users et
 * tickets ne peuvent rencontrer aucune ligne orpheline.
 */
return new class extends Migration
{

    public function up(): void
    {
        Schema::create('api_clients', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('company_id')->nullable()->index();
            $table->string('name', 100);
            $table->string('key_prefix', 16)->unique();
            $table->char('key_hash', 64);
            // Liste d'adresses IP autorisees ; null = toute origine.
            $table->json('allowed_ips')->nullable();
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->unsignedInteger('created_by')->nullable();
            $table->timestamps();
        });

        Schema::create('portal_api_logs', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedInteger('api_client_id')->nullable()->index();
            $table->uuid('request_id')->index();
            $table->string('method', 10);
            $table->string('path', 191);
            $table->string('external_id', 100)->nullable()->index();
            $table->unsignedSmallInteger('http_status');
            $table->string('error_code', 50)->nullable();
            $table->unsignedInteger('ticket_id')->nullable()->index();
            $table->string('ip', 45)->nullable();
            $table->unsignedInteger('duration_ms')->nullable();
            $table->timestamp('created_at')->nullable()->index();
        });

        Schema::create('client_access_tokens', function (Blueprint $table) {
            $table->increments('id');
            $table->unsignedInteger('user_id');
            $table->char('token_hash', 64)->unique();
            $table->timestamp('expires_at');
            $table->timestamp('last_used_at')->nullable();
            $table->timestamp('revoked_at')->nullable();
            $table->timestamps();

            $table->foreign('user_id')->references('id')->on('users')->onDelete('cascade');
            $table->index(['user_id', 'revoked_at'], 'client_access_tokens_user_actifs');
        });

        Schema::create('ticket_notifications', function (Blueprint $table) {
            $table->bigIncrements('id');
            $table->unsignedInteger('ticket_id');
            $table->unsignedInteger('ticket_reply_id')->nullable();
            $table->string('event', 50);
            $table->string('recipient_email', 191);
            $table->string('status', 20)->default('pending');
            $table->unsignedTinyInteger('attempts')->default(0);
            $table->timestamp('next_attempt_at')->nullable();
            $table->text('last_error')->nullable();
            $table->timestamp('sent_at')->nullable();
            $table->timestamps();

            $table->foreign('ticket_id')->references('id')->on('tickets')->onDelete('cascade');
            $table->index('ticket_id', 'ticket_notifications_ticket');
            $table->index(['status', 'next_attempt_at'], 'ticket_notifications_a_relancer');
        });

        Schema::create('ticket_sequences', function (Blueprint $table) {
            $table->unsignedSmallInteger('year')->primary();
            $table->unsignedInteger('last_number')->default(0);
            $table->timestamps();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('ticket_sequences');
        Schema::dropIfExists('ticket_notifications');
        Schema::dropIfExists('client_access_tokens');
        Schema::dropIfExists('portal_api_logs');
        Schema::dropIfExists('api_clients');
    }

};
