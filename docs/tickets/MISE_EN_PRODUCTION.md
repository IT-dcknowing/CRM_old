# Module Tickets — mise en production

Procédure à dérouler une fois, lors du premier déploiement du module. Elle complète la procédure
habituelle (`git pull`, `composer install`, caches…) du guide de déploiement général.

## 1. Avant le déploiement

- [ ] Sauvegarder la base de production.
- [ ] Vérifier la configuration PHP : `post_max_size` d'au moins **16M**. Les pièces jointes arrivent en base64,
      soit environ un tiers de plus que les 10 Mo autorisés. Avec Nginx : `client_max_body_size 16m;`.
- [ ] Vérifier que `APP_URL` est l'adresse publique en `https` : les liens de suivi envoyés par la commande
      de relance sont construits à partir de cette valeur.
- [ ] Vérifier que la messagerie de l'entreprise fonctionne (Paramètres > E-mail, bouton de test).

## 2. Déploiement

```bash
php artisan down
git pull
composer install --no-dev --optimize-autoloader
php artisan migrate --force          # tables et colonnes du module, permissions, activation du module
php artisan config:cache             # nouveau fichier config/tickets.php
php artisan route:cache
php artisan view:clear
php artisan up
```

Les migrations du module sont additives : elles ne modifient ni ne suppriment aucune donnée existante.

## 3. Variables d'environnement (`.env`)

| Variable | Défaut | Rôle |
|---|---|---|
| `TICKETS_CLIENT_LINK_DAYS` | `90` | Durée de validité d'un lien de suivi, en jours |
| `TICKETS_CLIENT_ACK_EMAIL` | `true` | Accusé de réception envoyé par TaskFlow. `false` si le portail garde sa propre confirmation |

Relancer `php artisan config:cache` après toute modification.

## 4. Cron (obligatoire)

```
* * * * * cd /chemin/vers/taskflow && php artisan schedule:run >> /dev/null 2>&1
```

Il relance les e-mails en échec toutes les 5 minutes (`tickets:retry-notifications`).

## 5. Paramétrage

- [ ] **Rôles et permissions** : attribuer `view_tickets`, `edit_tickets`, `reply_ticket_client` aux rôles
      concernés, et `view_tickets` = « Tout » à la Direction (voir [ADMINISTRATION.md](ADMINISTRATION.md)).
- [ ] **Départements** : chaque collaborateur qui traite des tickets est rattaché à son département.
- [ ] **Paramètres > Tickets** : rattacher chaque service à son département.

## 6. Ouverture au portail

1. Créer la clé de production, limitée à l'adresse IP du serveur du portail :
   ```bash
   php artisan tickets:api-key-create "Portail Clients DC-KNOWING" --ip=<IP du serveur du portail>
   ```
2. Transmettre la clé par un canal sûr, séparément de l'URL `https://<domaine>/api/v1/portal`.
3. Convenir avec le développeur du portail de l'accusé de réception : qui l'envoie, le portail ou TaskFlow ?
4. Faire exécuter la collection Postman (`docs/api/portail-clients/postman/`) contre la production avec la clé,
   puis vérifier dans TaskFlow que les demandes de recette sont arrivées. Les fermer ensuite.
5. Surveiller les premiers jours : `php artisan tickets:api-key-list` (dernière utilisation) et la table
   `portal_api_logs` (statuts 4xx/5xx).

## 7. Retour arrière

Le module peut être désactivé sans perte de données : révoquer la clé (`tickets:api-key-revoke`) coupe l'API,
et désactiver le module dans Paramètres > Modules masque les écrans. Les migrations du module disposent
d'un `down()`, mais un `migrate:rollback` en production supprimerait les tickets reçus : à éviter.
