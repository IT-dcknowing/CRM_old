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

    // Accuse de reception envoye par TaskFlow a la creation du ticket. A
    // desactiver si le Portail Clients envoie deja sa propre confirmation,
    // pour que le client ne recoive pas deux e-mails.
    'client_acknowledgment' => (bool) env('TICKETS_CLIENT_ACK_EMAIL', true),

];
