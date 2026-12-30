# Guide d'intégration — API TaskFlow pour le Portail Clients DC-KNOWING

| | |
|---|---|
| **Version** | 1.1 |
| **Date** | 30 décembre 2026 |
| **Public** | Développeur du Portail Clients DC-KNOWING |
| **Spécification de référence** | [`openapi.yaml`](openapi.yaml) (OpenAPI 3.0) — fait foi en cas d'écart avec ce guide |

> **Statut :** l'API est implémentée côté TaskFlow et validée par la collection Postman fournie
> (dossier [`postman/`](postman/)). Il vous reste à recevoir l'URL et la clé de l'environnement
> à utiliser (§2), puis à développer l'appel côté portail.

---

## 1. En bref

Quand un visiteur soumet le formulaire de demande du portail, **le serveur du portail** envoie la demande à TaskFlow par un appel HTTPS `POST` en JSON. TaskFlow crée un ticket, répond avec sa **référence** (ex. `TCK-2026-0001`), puis envoie lui-même au client l'e-mail d'accusé de réception contenant son lien de suivi.

```
Visiteur ──formulaire──▶ Portail (serveur) ──POST /tickets (JSON + clé API)──▶ TaskFlow
                              ◀──── 201 { reference: "TCK-2026-0001" } ─────────┘
                                                                         │
                                                  e-mail d'accusé de réception + lien de suivi
                                                                         ▼
                                                                      Client
```

Ce que vous avez à faire côté portail :

1. Stocker la clé API dans une variable d'environnement.
2. Attribuer à chaque demande un identifiant unique et stable (`external_id`).
3. Envoyer la demande en JSON à `POST /tickets`.
4. Afficher la référence renvoyée au visiteur.
5. En cas d'erreur réseau ou d'erreur `5xx`/`429`, **renvoyer la même demande** plus tard (voir §7).

Vous n'avez **rien à installer** et aucune bibliothèque spécifique n'est requise : tout langage capable d'émettre une requête HTTPS avec un corps JSON convient.

---

## 2. Informations de connexion

| Élément | Valeur |
|---|---|
| URL de base (production) | `https://tacheflux.dc-knowing.com/api/v1/portal` |
| URL de base (recette) | communiquée séparément |
| Protocole | HTTPS uniquement (les appels HTTP sont refusés) |
| Format | `Content-Type: application/json` — UTF-8 |
| Authentification | `Authorization: Bearer <clé API>` |
| Limite de débit | 60 requêtes par minute et par clé |
| Délai de réponse conseillé côté portail | 30 secondes maximum (timeout) |

### 2.1 La clé API

- La clé vous est transmise par l'équipe TaskFlow **par un canal sécurisé** (jamais par e-mail en clair avec l'URL).
- Elle est différente en recette et en production.
- Elle a la forme `tfp_` + 8 caractères + `_` + 40 caractères (ex. `tfp_ab12cd34_…`). Le début (`tfp_ab12cd34`) n'est pas secret : c'est ce que vous pouvez citer pour désigner la clé auprès de l'équipe TaskFlow.
- Conservez-la **côté serveur uniquement** (fichier `.env`, coffre de secrets…). Ne l'incluez jamais dans le code source versionné, dans du JavaScript exécuté par le navigateur, ni dans les journaux.
- Elle peut être révoquée et remplacée à tout moment. En cas de doute sur une fuite, prévenez l'équipe TaskFlow : une nouvelle clé est émise et l'ancienne désactivée.

> ⚠️ **Important :** l'appel à TaskFlow doit partir du **serveur** du portail, après la soumission du formulaire. Un appel depuis le navigateur du visiteur exposerait la clé API à n'importe qui.

### 2.2 En-têtes à envoyer

| En-tête | Obligatoire | Valeur |
|---|---|---|
| `Authorization` | oui | `Bearer <clé API>` |
| `Content-Type` | oui (POST) | `application/json` |
| `Accept` | conseillé | `application/json` |
| `X-Request-Id` | non | identifiant de corrélation de votre choix (1 à 100 caractères imprimables), renvoyé dans l'en-tête de réponse `X-Client-Request-Id` |

Chaque réponse de TaskFlow contient un en-tête `X-Request-Id` et un champ `request_id` : c'est l'identifiant attribué à l'appel **par TaskFlow**. **Journalisez-le** : c'est ce qui nous permet de retrouver un appel précis en cas d'incident.

---

## 3. Liste des endpoints

| Méthode | URL | Rôle |
|---|---|---|
| `GET` | `/ping` | Vérifier la connexion et la validité de la clé |
| `POST` | `/tickets` | Transmettre une demande (crée un ticket) |
| `GET` | `/tickets/{external_id}` | Vérifier la réception et le statut d'une demande |
| `GET` | `/referentiels` | Obtenir les codes des services, des natures de demande et les limites des pièces jointes |

---

## 4. `POST /tickets` — Transmettre une demande

### 4.1 Champs

| Champ | Type | Obligatoire | Règles |
|---|---|---|---|
| `external_id` | texte | **oui** | Identifiant unique **et stable** de la demande côté portail. 1 à 100 caractères parmi `A-Z a-z 0-9 . _ : -`. Ex. `PORTAIL-2026-000123` ou un UUID. |
| `submitted_at` | date ISO 8601 | **oui** | Date/heure de soumission du formulaire, avec fuseau. Ex. `2026-12-29T10:15:00+00:00` |
| `client.name` | texte | **oui** | Nom et prénom, 2 à 150 caractères |
| `client.email` | e-mail | **oui** | 191 caractères max. Sert à identifier le client et à lui envoyer l'accusé de réception |
| `client.phone` | texte | non | 30 caractères max |
| `client.company` | texte | non | Raison sociale, 150 caractères max |
| `client.external_client_id` | texte | non | Identifiant du client dans le portail, s'il existe. Améliore la reconnaissance des clients récurrents |
| `application` | texte | non | Application concernée, telle que nommée sur le portail (ex. `TaxFlow`). 150 caractères max. Affichée sur le ticket, filtrable dans TaskFlow et visible du client |
| `service` | texte | non | Service demandé (abonnement à une application, expertise comptable, formation…) : **code** (de préférence) ou libellé. Voir `/referentiels`. TaskFlow en déduit le service interne chargé de la demande |
| `request_type` | texte | non | Nature de la demande : **code** (de préférence) ou libellé. Voir `/referentiels` |
| `subject` | texte | **oui** | Objet, 3 à 200 caractères |
| `description` | texte | **oui** | Description, 10 000 caractères max. Texte brut (le HTML est neutralisé) |
| `attachments` | liste | non | 5 fichiers max — voir §4.2 |
| `metadata` | objet | non | 20 paires clé/valeur texte max (500 caractères par valeur). Ex. page d'origine, langue. Conservé avec le ticket |

Les champs non listés sont **refusés** (erreur `422`). Un code `service` ou `request_type` absent ou inconnu de TaskFlow est **accepté** : le ticket est alors orienté manuellement par l'équipe.

### 4.2 Pièces jointes

Chaque fichier est envoyé dans le JSON, encodé en **base64 standard** (sans préfixe `data:...;base64,`) :

```json
{ "filename": "cahier-des-charges.pdf", "mime_type": "application/pdf", "content_base64": "JVBERi0xLjQK..." }
```

| Limite | Valeur |
|---|---|
| Nombre de fichiers | 5 maximum |
| Taille par fichier (après décodage) | 4 Mo |
| Taille totale (après décodage) | 10 Mo |
| Types acceptés | PDF (`application/pdf`), JPEG (`image/jpeg`), PNG (`image/png`), Word `.docx`, Excel `.xlsx` |

TaskFlow vérifie le **contenu réel** de chaque fichier, pas seulement le `mime_type` déclaré : un fichier dont le contenu ne correspond pas est refusé (`422`). Nous vous recommandons d'appliquer les mêmes limites dans le formulaire du portail, pour prévenir le visiteur avant l'envoi.

### 4.3 Exemple de requête

```http
POST /api/v1/portal/tickets HTTP/1.1
Host: tacheflux.dc-knowing.com
Authorization: Bearer <clé API>
Content-Type: application/json
Accept: application/json

{
  "external_id": "PORTAIL-2026-000123",
  "submitted_at": "2026-12-29T10:15:00+00:00",
  "client": {
    "name": "Awa Kone",
    "email": "awa.kone@exemple.ci",
    "phone": "+225 07 00 00 00 00",
    "company": "Société Exemple SARL",
    "external_client_id": "CLI-4589"
  },
  "application": "TaxFlow",
  "service": "abonnement_application",
  "request_type": "devis",
  "subject": "Demande de devis pour la mise en place de TaskFlow",
  "description": "Bonjour, nous souhaitons un devis pour 25 utilisateurs avec le module Contrats.",
  "attachments": [
    { "filename": "cahier-des-charges.pdf", "mime_type": "application/pdf", "content_base64": "JVBERi0xLjQK..." }
  ],
  "metadata": { "page_origine": "/solutions/taskflow", "langue": "fr" }
}
```

### 4.4 Réponse — demande créée (`201 Created`)

```json
{
  "success": true,
  "duplicate": false,
  "data": {
    "reference": "TCK-2026-0001",
    "external_id": "PORTAIL-2026-000123",
    "application": "TaxFlow",
    "status": "open",
    "status_label": "Ouvert",
    "received_at": "2026-12-29T10:15:02+00:00",
    "updated_at": "2026-12-29T10:15:02+00:00",
    "attachments_received": 1
  },
  "request_id": "3b6f8a2e-1c4d-4e7a-8f90-6a1b2c3d4e5f"
}
```

**C'est la confirmation de réception.** Enregistrez la `reference` avec la demande dans le portail et affichez-la au visiteur (ex. « Votre demande a bien été enregistrée sous la référence TCK-2026-0001. Un e-mail de confirmation vous a été envoyé. »).

### 4.5 Réponse — demande déjà reçue (`200 OK`)

Si vous renvoyez une demande dont l'`external_id` a déjà été reçu, **avec le même contenu**, TaskFlow ne crée pas de second ticket et renvoie le ticket existant avec `"duplicate": true` (même structure qu'au §4.4, statut à jour). Traitez ce cas **comme un succès**.

---

## 5. Autres endpoints

### 5.1 `GET /tickets/{external_id}` — vérifier une demande

Utile lorsque vous n'avez pas reçu de réponse (timeout) et voulez savoir si la demande est arrivée, ou pour afficher le statut dans le portail.

```http
GET /api/v1/portal/tickets/PORTAIL-2026-000123
Authorization: Bearer <clé API>
```

- `200` : même structure que le §4.4 (sans `duplicate`), avec le statut actuel.
- `404` (`NOT_FOUND`) : la demande n'a pas été reçue → vous pouvez la renvoyer.

Seules les demandes transmises avec votre clé sont consultables.

**Statuts possibles :**

| `status` | `status_label` | Signification |
|---|---|---|
| `open` | Ouvert | Demande reçue |
| `todo` | À faire | Enregistrée, en attente de prise en charge |
| `in_progress` | En cours | En cours de traitement |
| `pending` | En attente du client | Un complément d'information est attendu du client |
| `resolved` | Terminé | Traitement effectué, résultat disponible |
| `closed` | Fermé | Dossier clôturé |

Utilisez la valeur technique `status` dans votre code (les libellés peuvent évoluer).

### 5.2 `GET /referentiels` — listes de valeurs

Renvoie les codes reconnus pour `service` et `request_type`, et les limites des pièces jointes. Vous pouvez l'appeler pour alimenter les listes déroulantes du formulaire (une mise en cache d'une heure côté portail est suffisante).

```json
{
  "success": true,
  "data": {
    "services": [
      { "code": "abonnement_application", "label": "Abonnement à une application" },
      { "code": "expertise_comptable", "label": "Expertise comptable / adhésion au cabinet" },
      { "code": "formation", "label": "Inscription à une formation" },
      { "code": "autre", "label": "Autre demande" }
    ],
    "request_types": [
      { "code": "information", "label": "Demande d'information" },
      { "code": "devis", "label": "Demande de devis" },
      { "code": "adhesion", "label": "Demande d'adhésion" },
      { "code": "abonnement", "label": "Demande d'abonnement" },
      { "code": "assistance_technique", "label": "Assistance technique" },
      { "code": "developpement_specifique", "label": "Développement spécifique" },
      { "code": "administratif", "label": "Demande administrative" },
      { "code": "contractuel", "label": "Demande contractuelle" }
    ],
    "limits": {
      "max_attachments": 5,
      "max_file_size_bytes": 4194304,
      "max_total_size_bytes": 10485760,
      "allowed_mime_types": ["application/pdf", "image/jpeg", "image/png", "application/vnd.openxmlformats-officedocument.wordprocessingml.document", "application/vnd.openxmlformats-officedocument.spreadsheetml.sheet"]
    }
  },
  "request_id": "5e6f7a8b-9c0d-4e1f-8a2b-3c4d5e6f7a8b"
}
```

> Extrait indicatif : la liste complète et à jour des services et natures est toujours celle renvoyée par cet endpoint. Elle peut évoluer côté TaskFlow sans modification du portail.

### 5.3 `GET /ping` — test de connexion

Renvoie `200` si la clé est valide. À utiliser lors de la mise en place et pour la supervision.

```json
{ "success": true, "data": { "api_version": "1.0", "client": "portail-clients", "server_time": "2026-12-29T13:48:16+00:00" }, "request_id": "..." }
```

---

## 6. Erreurs

Toutes les erreurs ont le même format :

```json
{
  "success": false,
  "error": {
    "code": "VALIDATION_ERROR",
    "message": "Les données transmises sont invalides.",
    "details": {
      "client.email": ["L'adresse e-mail n'est pas valide."],
      "attachments.0.mime_type": ["Type de fichier non autorisé."]
    }
  },
  "request_id": "7a8b9c0d-1e2f-4a3b-8c4d-6e7f8a9b0c1d"
}
```

Basez votre traitement sur le **code HTTP** et sur `error.code` (stables), pas sur `message` (susceptible d'évoluer).

| HTTP | `error.code` | Cause | Action côté portail |
|---|---|---|---|
| `200` | — | Demande déjà reçue | **Succès** — rien à faire |
| `201` | — | Demande créée | **Succès** |
| `401` | `UNAUTHENTICATED` | Clé absente ou invalide | Ne pas renvoyer. Vérifier la configuration, alerter |
| `403` | `FORBIDDEN` | Clé révoquée ou origine non autorisée | Ne pas renvoyer. Contacter l'équipe TaskFlow |
| `404` | `NOT_FOUND` | Demande inconnue (`GET`) | Pour un `GET` de vérification : la demande peut être renvoyée |
| `409` | `IDEMPOTENCY_CONFLICT` | `external_id` déjà utilisé pour une demande **différente** | Ne pas renvoyer. Bug de génération d'identifiant côté portail |
| `413` | `PAYLOAD_TOO_LARGE` | Pièces jointes trop volumineuses | Ne pas renvoyer tel quel. Réduire ou retirer les fichiers |
| `415` | `UNSUPPORTED_MEDIA_TYPE` | Corps non JSON | Corriger l'appel |
| `422` | `VALIDATION_ERROR` | Données invalides (détail par champ dans `details`) | Ne pas renvoyer tel quel. Corriger les données |
| `429` | `RATE_LIMITED` | Trop de requêtes | **Renvoyer** après le délai de l'en-tête `Retry-After` (secondes) |
| `500` | `INTERNAL_ERROR` | Erreur TaskFlow | **Renvoyer** plus tard (§7) |
| `503` | `SERVICE_UNAVAILABLE` | Maintenance | **Renvoyer** plus tard (§7) |
| — | — | Timeout, coupure réseau, erreur DNS/TLS | **Renvoyer** plus tard (§7) |

---

## 7. Fiabilité : renvois et doublons

### 7.1 Le principe

L'`external_id` garantit qu'**une même demande ne crée jamais deux tickets**, même si elle est envoyée plusieurs fois. Vous pouvez donc renvoyer une demande sans risque dès que vous avez un doute sur sa réception.

Deux règles à respecter :

1. **Générez l'`external_id` une seule fois**, au moment où la demande est enregistrée dans le portail, et conservez-le avec elle. Ne le régénérez jamais lors d'un renvoi.
2. **Renvoyez le même contenu.** TaskFlow compare `client.email`, `subject` et `description` : s'ils diffèrent pour un `external_id` déjà reçu, la requête est refusée (`409`).

### 7.2 Stratégie de renvoi recommandée

Nous conseillons d'enregistrer d'abord la demande dans la base du portail avec un état « à transmettre », puis de la transmettre (immédiatement, puis par une tâche planifiée en cas d'échec) :

| Tentative | Délai après l'échec précédent |
|---|---|
| 1 | immédiate (lors de la soumission) |
| 2 | 1 minute |
| 3 | 5 minutes |
| 4 | 30 minutes |
| 5 | 2 heures |
| 6 et suivantes | toutes les 6 heures pendant 48 h, puis alerte à un administrateur |

Ne renvoyez que dans les cas indiqués « Renvoyer » au §6. Pour `429` et `503`, respectez `Retry-After` s'il est présent.

Ainsi, **le visiteur n'est jamais bloqué** par une indisponibilité temporaire de TaskFlow : le portail peut lui confirmer l'enregistrement de sa demande, et la référence TaskFlow arrivera par e-mail dès la transmission réussie.

---

## 8. Ce que fait TaskFlow après réception

À titre d'information (aucune action requise de votre part) :

1. Recherche du client par e-mail (puis par `external_client_id`) ; création de la fiche client s'il est inconnu.
2. Création du ticket avec une référence unique, et orientation automatique vers l'équipe concernée selon le service demandé.
3. Envoi au client d'un **e-mail d'accusé de réception** contenant la référence et un **lien personnel sécurisé** vers son espace de suivi.
4. Notification interne de l'équipe concernée.
5. Par la suite, le client est informé par e-mail des étapes importantes (prise en charge, demande de complément, résultat, clôture).

> **À coordonner :** TaskFlow envoyant désormais l'accusé de réception au client, il est conseillé que le portail **n'envoie plus sa propre confirmation au client** (pour éviter un double e-mail). La notification interne envoyée par le portail à l'entreprise peut également devenir inutile. Ce point est à convenir ensemble : si vous préférez conserver la confirmation du portail, TaskFlow peut désactiver la sienne (réglage côté TaskFlow, aucune modification de l'API).

Le lien de suivi n'est **pas** renvoyé dans la réponse de l'API : il est strictement personnel et transmis uniquement par e-mail au client.

---

## 9. Exemples d'intégration

Les exemples suivants lisent la clé et l'URL dans des variables d'environnement `TASKFLOW_API_URL` (ex. `https://tacheflux.dc-knowing.com/api/v1/portal`) et `TASKFLOW_API_KEY`.

### 9.1 cURL (ligne de commande — tests)

```bash
# Test de connexion
curl -s "$TASKFLOW_API_URL/ping" \
  -H "Authorization: Bearer $TASKFLOW_API_KEY" -H "Accept: application/json"

# Envoi d'une demande
curl -s -X POST "$TASKFLOW_API_URL/tickets" \
  -H "Authorization: Bearer $TASKFLOW_API_KEY" \
  -H "Content-Type: application/json" -H "Accept: application/json" \
  -d '{
        "external_id": "TEST-0001",
        "submitted_at": "2026-12-29T10:15:00+00:00",
        "client": { "name": "Test Portail", "email": "test@exemple.ci" },
        "subject": "Demande de test",
        "description": "Message envoyé depuis cURL."
      }'

# Vérification
curl -s "$TASKFLOW_API_URL/tickets/TEST-0001" \
  -H "Authorization: Bearer $TASKFLOW_API_KEY" -H "Accept: application/json"
```

### 9.2 PHP (extension cURL, sans dépendance)

```php
<?php
/**
 * Transmet une demande à TaskFlow.
 * Retourne ['ok' => bool, 'retry' => bool, 'status' => int, 'body' => array|null]
 */
function envoyerDemandeTaskFlow(array $demande): array
{
    $url = rtrim(getenv('TASKFLOW_API_URL'), '/') . '/tickets';

    $ch = curl_init($url);
    curl_setopt_array($ch, [
        CURLOPT_POST           => true,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_CONNECTTIMEOUT => 10,
        CURLOPT_TIMEOUT        => 30,
        CURLOPT_HTTPHEADER     => [
            'Authorization: Bearer ' . getenv('TASKFLOW_API_KEY'),
            'Content-Type: application/json',
            'Accept: application/json',
        ],
        CURLOPT_POSTFIELDS     => json_encode($demande, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
    ]);

    $reponse = curl_exec($ch);
    $status  = curl_getinfo($ch, CURLINFO_HTTP_CODE);
    $erreur  = curl_errno($ch);
    curl_close($ch);

    if ($erreur !== 0) {                       // timeout, réseau, TLS…
        return ['ok' => false, 'retry' => true, 'status' => 0, 'body' => null];
    }

    $body = json_decode((string) $reponse, true);

    return [
        'ok'     => in_array($status, [200, 201], true),
        'retry'  => in_array($status, [429, 500, 502, 503, 504], true),
        'status' => $status,
        'body'   => $body,
    ];
}

// Exemple d'utilisation
$demande = [
    'external_id'  => 'PORTAIL-2026-000123',          // généré et stocké une seule fois
    'submitted_at' => date(DATE_ATOM),
    'client'       => ['name' => 'Awa Kone', 'email' => 'awa.kone@exemple.ci'],
    'request_type' => 'devis',
    'subject'      => 'Demande de devis',
    'description'  => 'Bonjour, ...',
    'attachments'  => [[
        'filename'       => 'cahier-des-charges.pdf',
        'mime_type'      => 'application/pdf',
        'content_base64' => base64_encode(file_get_contents('/chemin/vers/cahier-des-charges.pdf')),
    ]],
];

$resultat = envoyerDemandeTaskFlow($demande);

if ($resultat['ok']) {
    $reference = $resultat['body']['data']['reference'];   // ex. TCK-2026-0001 → à enregistrer
} elseif ($resultat['retry']) {
    // conserver la demande à l'état "à transmettre" et replanifier (§7.2)
} else {
    // erreur définitive (401, 403, 409, 413, 422…) : journaliser body.error et request_id, alerter
}
```

### 9.3 JavaScript / Node.js (18 ou plus, `fetch` natif — côté serveur uniquement)

```javascript
async function envoyerDemandeTaskFlow(demande) {
  const controller = new AbortController();
  const timer = setTimeout(() => controller.abort(), 30_000);

  try {
    const res = await fetch(`${process.env.TASKFLOW_API_URL}/tickets`, {
      method: 'POST',
      headers: {
        Authorization: `Bearer ${process.env.TASKFLOW_API_KEY}`,
        'Content-Type': 'application/json',
        Accept: 'application/json',
      },
      body: JSON.stringify(demande),
      signal: controller.signal,
    });

    const body = await res.json().catch(() => null);
    return {
      ok: res.status === 200 || res.status === 201,
      retry: [429, 500, 502, 503, 504].includes(res.status),
      status: res.status,
      body,
    };
  } catch (err) {
    // timeout ou erreur réseau : à renvoyer plus tard
    return { ok: false, retry: true, status: 0, body: null };
  } finally {
    clearTimeout(timer);
  }
}

// Pièce jointe depuis un fichier (Node.js)
// const fs = require('node:fs');
// const contenu = fs.readFileSync('cahier-des-charges.pdf').toString('base64');
```

---

## 10. Mise en service — liste de contrôle

**Recette**

> Une collection Postman prête à l'emploi vérifie l'essentiel de cette liste en une commande :
> `postman/TaskFlow-Portail.postman_collection.json` (avec l'environnement `postman/TaskFlow-Portail.postman_environment.json`,
> où renseigner `baseUrl` et `apiKey`). Dans Postman : *Import*, puis *Run collection*. En ligne de commande :
> `postman collection run TaskFlow-Portail.postman_collection.json -e TaskFlow-Portail.postman_environment.json`.
> Chaque exécution crée deux demandes de test.

- [ ] Clé de recette reçue et stockée en variable d'environnement
- [ ] `GET /ping` renvoie `200`
- [ ] Une demande minimale renvoie `201` et une référence `TCK-…`
- [ ] Le renvoi de la même demande renvoie `200` avec `"duplicate": true`
- [ ] Une demande avec pièce jointe PDF est acceptée ; un fichier non autorisé renvoie `422`
- [ ] Un e-mail invalide renvoie `422` avec le détail par champ
- [ ] Une clé erronée renvoie `401`
- [ ] Le mécanisme de renvoi fonctionne (simuler une indisponibilité)
- [ ] La référence est affichée au visiteur et enregistrée dans le portail
- [ ] Le `request_id` est journalisé côté portail
- [ ] Double e-mail au client évité (§8)

**Production**

- [ ] Clé de production reçue, stockée, distincte de celle de recette
- [ ] Données de test supprimées / non envoyées en production
- [ ] Alerte en place en cas d'échec définitif ou de renvois épuisés

---

## 11. Contact et évolutions

- Pour toute question, communiquer le `request_id` de l'appel concerné et l'heure approximative.
- Les évolutions compatibles (nouveaux champs **facultatifs** en entrée, nouveaux champs en sortie) peuvent être ajoutées sans changer de version : **ignorez les champs de réponse que vous ne connaissez pas**.
- Toute évolution incompatible fera l'objet d'une nouvelle version d'URL (`/api/v2/...`), l'ancienne restant disponible pendant une période de transition convenue.

### Historique

| Version | Date | Modifications |
|---|---|---|
| 1.0-draft | 29/12/2026 | Première version du contrat d'interface |
| 1.0-draft | 29/12/2026 | Format de la clé précisé ; votre `X-Request-Id` est renvoyé dans `X-Client-Request-Id` ; `external_id` accepte le tiret bas (`_`) |
| 1.0 | 30/12/2026 | API implémentée et recettée (collection Postman fournie) ; l'accusé de réception TaskFlow peut être désactivé (§8) |
| 1.1 | 30/12/2026 | Nouveau champ facultatif `application` (application concernée, ex. `TaxFlow`), renvoyé dans les réponses. Évolution compatible : aucun changement obligatoire côté portail |
