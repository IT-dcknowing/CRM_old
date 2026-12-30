# Module Tickets — guide d'administration

Pour l'administrateur de TaskFlow. Les aspects techniques de l'API (clés, journal, limites) sont dans
[docs/api/portail-clients/EXPLOITATION.md](../api/portail-clients/EXPLOITATION.md).

## 1. Principe

Chaque demande soumise sur le Portail Clients devient un ticket `TCK-AAAA-NNNN` dans TaskFlow.
Le ticket est orienté vers un **département** selon le service demandé. Ensuite, il est pris en charge,
attribué, transféré et suivi jusqu'à sa clôture. Le client suit l'avancement depuis un espace personnel,
grâce à un lien reçu par e-mail.

## 2. Qui voit quoi

Le module s'appuie sur l'appartenance aux départements (fiche employé, champ « Département »).
Il n'y a pas de rôle « responsable de département » : tous les membres d'un département voient
ses tickets et sont prévenus des nouveaux.

| Permission (Rôles et permissions) | Effet |
|---|---|
| `view_tickets` | « Tout » : voit tous les tickets (Direction). « Ajouté / Possédé / Les deux » : tickets de son département et ceux qui lui sont attribués. « Aucun » : aucun accès |
| `edit_tickets` | Traiter : changer le statut, prendre en charge, attribuer, transférer, priorité, échéance, notes internes |
| `reply_ticket_client` | Écrire au client (réponses, messages joints aux statuts, documents mis à disposition, liens de suivi) |
| `delete_tickets` | « Tout » uniquement : supprimer un ticket (à éviter : on ferme plutôt un ticket) |
| `manage_ticket_settings` | « Tout » : accès à Paramètres > Tickets |

Le rôle **admin** a tous les droits, sans restriction de département.

> Un collaborateur sans département ne voit que les tickets qui lui sont attribués.
> Pour prendre un ticket en charge, il faut être membre de son département. Un admin ou un membre
> de la Direction le transfère d'abord vers son propre département.

## 3. Orientation automatique (Paramètres > Tickets)

Chaque **service** que le portail peut envoyer (liste exposée au portail par `GET /referentiels`) est rattaché
à un département. Une demande pour ce service arrive directement dans ce département.

- Un service sans département, un service inconnu, ou un département sans membre actif :
  le ticket reste **« à orienter »**. L'admin et la Direction sont prévenus, puis l'orientent à la main
  (transfert ou attribution).
- Désactiver un service le retire de la liste proposée au portail.

## 4. Cycle de vie d'un ticket

`Ouvert` → `À faire` → `En cours` → `En attente du client` → `Terminé` → `Fermé`

- La première prise en charge passe le ticket « En cours » et l'attribue à la personne qui l'a prise.
- Un ticket terminé ou fermé ne peut être rouvert que par un utilisateur qui voit tous les tickets.
- Chaque action est tracée dans l'historique, avec l'ancienne et la nouvelle valeur.
- Les **notes internes** ne sont jamais visibles par le client et n'envoient aucun e-mail.

## 5. Communication avec le client

| Étape | E-mail au client |
|---|---|
| Réception | Accusé de réception (désactivable si le portail envoie déjà le sien : `TICKETS_CLIENT_ACK_EMAIL=false`) |
| Prise en charge, attente du client, autre évolution, terminé, fermé | Si la case « informer le client » est cochée, ou si un message au client accompagne le changement |
| Réponse au client | Toujours, avec le message ; les documents joints sont annoncés |

Chaque e-mail contient la référence et un lien personnel vers l'espace de suivi. La fiche ticket affiche
l'état de chaque e-mail (envoyé, nouvel essai prévu, échec) avec un bouton **Renvoyer**.

**Espace de suivi du client** (`/suivi`) : il montre les demandes du client, les réponses, les documents
marqués « visible par le client » et un historique simplifié. Depuis la fiche ticket, la carte
« Espace de suivi du client » permet d'**envoyer un nouveau lien** ou de **révoquer les liens**
(e-mail transféré, changement d'interlocuteur…). Un client qui a perdu son lien peut aussi en
redemander un depuis `/suivi/nouveau-lien`.

## 6. Tâches de fond

Le cron Laravel (`schedule:run`, chaque minute) doit tourner. Il relance toutes les 5 minutes les e-mails
en échec (`tickets:retry-notifications`). Sans cron, un e-mail raté n'est jamais renvoyé automatiquement.
