<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Application concernee par la demande (cahier des charges, paragraphes 3.3
 * et 5 : « l'application concernee », filtre « application »).
 *
 * Texte libre transmis par le Portail Clients (ex. « TaxFlow ») : la liste des
 * applications du portail n'est pas encore figee. Les tickets deja recus qui
 * l'avaient placee dans metadata.application sont repris.
 */
return new class extends Migration
{

    public function up(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->string('application', 150)->nullable()->after('service_id');
            $table->index('application', 'tickets_application');
        });

        DB::table('tickets')
            ->whereNull('application')
            ->whereNotNull('metadata')
            ->whereRaw("JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.portail.application')) IS NOT NULL")
            ->update(['application' => DB::raw("LEFT(TRIM(JSON_UNQUOTE(JSON_EXTRACT(metadata, '$.portail.application'))), 150)")]);
    }

    public function down(): void
    {
        Schema::table('tickets', function (Blueprint $table) {
            $table->dropIndex('tickets_application');
            $table->dropColumn('application');
        });
    }

};
