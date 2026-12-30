<?php

/*
|--------------------------------------------------------------------------
| Espace de suivi du client (module Tickets)
|--------------------------------------------------------------------------
*/

return [

    'title' => 'Suivi de mes demandes',
    'space' => 'Espace de suivi',
    'logout' => 'Se déconnecter',
    'back' => 'Retour à mes demandes',

    'dashboard' => [
        'hello' => 'Bonjour :name',
        'intro' => 'Retrouvez ici l\'avancement de vos demandes et les réponses de nos équipes.',
        'total' => 'Demandes',
        'active' => 'En cours',
        'done' => 'Terminées',
        'requests' => 'Mes demandes',
        'activity' => 'Dernières activités',
        'documents' => 'Documents',
        'no_requests' => 'Aucune demande pour le moment.',
        'no_activity' => 'Aucune activité récente.',
        'no_documents' => 'Aucun document mis à votre disposition.',
    ],

    'columns' => [
        'reference' => 'Référence',
        'application' => 'Application',
        'subject' => 'Objet',
        'submitted_at' => 'Soumise le',
        'status' => 'Statut',
        'updated_at' => 'Mise à jour',
    ],

    'show' => [
        'request' => 'Votre demande',
        'conversation' => 'Échanges',
        'history' => 'Historique',
        'details' => 'Informations',
        'you' => 'Vous',
        'team' => 'Équipe :name',
        'no_replies' => 'Pas encore de réponse : nos équipes reviennent vers vous dès que possible.',
        'pending_hint' => 'Nos équipes attendent un retour de votre part : consultez leur dernier message ci-dessous.',
    ],

    'history' => [
        'created' => 'Demande reçue',
        'reply' => 'Nouvelle réponse de nos équipes',
        'status' => 'Statut : :status',
    ],

    'link' => [
        'title' => 'Recevoir un lien d\'accès',
        'intro' => 'Saisissez l\'adresse e-mail utilisée lors de votre demande : nous vous enverrons un lien personnel pour accéder à votre espace de suivi.',
        'email' => 'adresse e-mail',
        'submit' => 'Recevoir mon lien',
    ],

    'invalid' => [
        'title' => 'Ce lien n\'est plus valide',
        'invalid' => 'Le lien utilisé a expiré, a été remplacé ou est incorrect. Demandez un nouveau lien ci-dessous.',
        'throttled' => 'Trop de tentatives depuis votre connexion. Patientez quelques minutes avant de réessayer.',
    ],

    'notices' => [
        'expired' => 'Votre session a expiré ou votre lien n\'est plus valide. Demandez un nouveau lien pour accéder à votre espace.',
        'logged_out' => 'Vous êtes déconnecté de votre espace de suivi.',
        'link_requested' => 'Si cette adresse correspond à une demande enregistrée, un lien d\'accès vient de vous être envoyé. Pensez à vérifier vos courriers indésirables.',
    ],

    'mail' => [
        'subject' => 'Votre lien d\'accès au suivi de vos demandes — :name',
        'intro' => 'Voici votre lien personnel pour suivre l\'avancement de vos demandes, consulter nos réponses et télécharger les documents mis à votre disposition.',
        'action' => 'Accéder à mon espace de suivi',
        'validity' => 'Ce lien est valable :days jours.',
        'personal' => 'Il vous est personnel : ne le transférez pas. Si vous n\'êtes pas à l\'origine de cette demande, ignorez simplement ce message.',
    ],

    'footer' => 'Espace personnel et confidentiel. Ne partagez pas votre lien d\'accès.',

];
