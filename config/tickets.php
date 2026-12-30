<?php

/*
|--------------------------------------------------------------------------
| Module Tickets
|--------------------------------------------------------------------------
*/

return [

    // Duree de validite, en jours, d'un lien personnel d'acces a l'espace
    // client (RG15). Chaque e-mail envoye au client contient un lien neuf.
    'client_link_days' => (int) env('TICKETS_CLIENT_LINK_DAYS', 90),

];
