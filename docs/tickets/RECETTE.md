# Module Tickets — correspondance avec la recette du cahier des charges

Scénarios du §16 du cahier des charges et preuves automatisées qui les couvrent.

- **PHPUnit** : `php vendor/bin/phpunit tests/Feature/Tickets tests/Unit/TicketStatusTest.php`
  (base de test `tacheflux_testing`, voir l'en-tête de `tests/Feature/Tickets/Concerns/TicketFixtures.php`).
- **Postman** : `docs/api/portail-clients/postman/` (le « faux portail », exécutable avec Postman CLI).

| N° | Scénario | Résultat attendu | Couvert par |
|---|---|---|---|
| 1 | Soumission depuis le portail | TaskFlow reçoit les informations | `PortalApiTest::test_une_demande_valide_cree_un_ticket_en_201` ; Postman « Créer une demande » |
| 2 | Première demande | Création du profil client | `TicketIntakeTest::test_une_premiere_demande_cree_le_client_et_le_ticket` |
| 3 | Nouvelle demande d'un client existant | Réutilisation du profil | `TicketIntakeTest::test_un_client_existant_est_reconnu_par_son_email`, `…_par_son_identifiant_portail`, `test_un_meme_telephone_signale_un_doublon_potentiel_sans_fusionner` |
| 4 | Réception valide | Création du ticket | `TicketIntakeTest::test_une_premiere_demande_cree_le_client_et_le_ticket` ; `PortalApiTest` (201) |
| 5 | Création du ticket | Référence unique attribuée | `TicketIntakeTest::test_les_references_se_suivent` ; Postman (format `TCK-AAAA-NNNN`) |
| 6 | Réception du ticket | Notification interne | `TicketNotificationsTest::test_un_nouveau_ticket_previent_les_membres_du_departement`, `test_un_ticket_a_orienter_previent_l_admin_et_la_direction` |
| 7 | Création du ticket | E-mail de confirmation au client | `TicketNotificationsTest::test_l_accuse_de_reception_part_avec_la_reference_et_le_lien_de_suivi`, `test_l_appel_du_portail_declenche_l_accuse_de_reception_apres_la_reponse` |
| 8 | Ouverture du lien personnel | Accès direct à l'espace individuel | `ClientSpaceTest::test_un_lien_valide_ouvre_l_espace_sans_connecter_le_client_a_l_administration` |
| 9 | Affectation d'un département | Ticket visible dans le département | `TicketIntakeTest::test_le_service_demande_oriente_vers_son_departement` ; `TicketAccessTest::test_un_collaborateur_voit_les_tickets_de_son_departement_et_ceux_qui_lui_sont_attribues` ; `TicketScreensTest::test_la_liste_s_affiche_et_respecte_le_perimetre_du_departement` |
| 10 | Attribution d'un collaborateur | Ticket visible dans ses demandes | `TicketWorkflowTest::test_prendre_en_charge_attribue_le_ticket_et_le_passe_en_cours`, `test_on_ne_peut_attribuer_qu_a_un_membre_du_departement` ; `TicketNotificationsTest::test_une_attribution_previent_le_collaborateur_mais_pas_l_auteur` |
| 11 | Modification du statut | Historique actualisé | `TicketWorkflowTest::test_changer_le_statut_trace_l_historique_et_emet_l_evenement` ; `TicketScreensTest::test_l_historique_est_rendu_en_phrases` |
| 12 | Réponse externe | E-mail et espace individuel actualisés | `TicketNotificationsTest::test_l_e_mail_de_reponse_reprend_le_message_et_annonce_les_documents` ; `ClientSpaceTest::test_le_detail_montre_les_reponses_mais_jamais_les_notes_internes` |
| 13 | Commentaire interne | Invisible pour le client | `ClientSpaceTest::test_le_detail_montre_les_reponses_mais_jamais_les_notes_internes`, `test_seuls_les_documents_mis_a_disposition_sont_telechargeables` ; `TicketNotificationsTest::test_les_notes_internes_ne_declenchent_aucun_e_mail` |
| 14 | Finalisation | Résultat communiqué au client | `TicketNotificationsTest::test_chaque_etape_communicable_produit_son_e_mail` (résultat et clôture) |
| 15 | Soumission répétée | Aucun ticket en double | `TicketIntakeTest::test_une_demande_renvoyee_ne_cree_pas_de_second_ticket`, `test_deux_envois_simultanes_ne_creent_qu_un_ticket` ; `PortalApiTest::test_le_renvoi_d_une_meme_demande_est_idempotent` ; Postman « Renvoyer la même demande » |
| 16 | Tentative d'accès non autorisé | Accès refusé | API : `PortalApiTest` (401, 403, 429, isolement entre clés). Espace client : `ClientSpaceTest::test_un_lien_inconnu_expire_ou_revoque_est_refuse`, `test_les_tentatives_repetees_sont_bloquees`, `test_le_client_ne_voit_que_ses_demandes`. Écrans internes : `TicketScreensTest::test_la_fiche_est_refusee_hors_du_perimetre` |
| 17 | Échec d'e-mail | Ticket conservé et nouvelle tentative | `TicketNotificationsTest::test_un_echec_d_envoi_programme_une_nouvelle_tentative_sans_bloquer_le_ticket`, `test_la_commande_relance_les_envois_echus_et_pas_les_autres`, `test_apres_la_derniere_tentative_l_envoi_est_abandonne` |
| 18 | Accès mobile | Interface adaptée | **Contrôle manuel** : l'espace client (`public/css/ticket-client.css`) passe en une colonne sous 860 px et affiche les demandes en cartes sous 640 px. À vérifier sur téléphone lors de la recette |

## Dernière exécution

| Date | PHPUnit | Postman (serveur local, base de dev, e-mails journalisés) |
|---|---|---|
| 30/12/2026 | 112 tests, 677 assertions, OK | 14 requêtes, 28 assertions, 0 échec |
