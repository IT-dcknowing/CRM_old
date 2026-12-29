<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;

/**
 * Active le module Tickets pour l'equipe interne (lot 3 : ecrans internes).
 *
 * Seuls les types « admin » et « employee » sont actives : le client
 * n'accede pas a l'administration, il suivra ses demandes depuis son espace
 * personnel (lien securise, lot 5).
 *
 * Garde-fou (voir 2026_10_01_000100_desactive_les_modules_retires) : un
 * module actif sans routes provoque des erreurs 500. L'activation n'a lieu
 * que si la route tickets.index existe.
 *
 * Reversible : down() desactive de nouveau ces deux types. Avant ce lot, le
 * module etait desactive partout, faute d'ecrans.
 *
 * Le cache user_modules_<id> est vide pour que l'effet soit immediat.
 */
return new class extends Migration
{

    private array $types = ['admin', 'employee'];

    public function up(): void
    {
        if (!Route::has('tickets.index')) {
            return;
        }

        DB::table('module_settings')
            ->where('module_name', 'tickets')
            ->whereIn('type', $this->types)
            ->update(['status' => 'active', 'updated_at' => now()]);

        $this->viderLeCacheDesModules();
    }

    public function down(): void
    {
        DB::table('module_settings')
            ->where('module_name', 'tickets')
            ->whereIn('type', $this->types)
            ->update(['status' => 'deactive', 'updated_at' => now()]);

        $this->viderLeCacheDesModules();
    }

    private function viderLeCacheDesModules(): void
    {
        DB::table('users')->orderBy('id')->select('id')->chunk(500, function ($users) {
            foreach ($users as $user) {
                cache()->forget('user_modules_' . $user->id);
            }
        });
    }

};
