# Suivi — TP Webservices REST avec versions

**Binôme** : ………………………………………………
**Classe / promotion** : ………………………………………………
**Dépôt Git** : ………………………………………………

> Remplissez ce fichier au fil du TP, après chaque partie. Il sera récupéré en fin de séance.
> Statuts possibles : `À faire` · `En cours` · `Fait` · `Bloqué`

---

## 1. Avancement

| Partie | Intitulé | Statut | Temps passé (min) | Commit (hash court) |
|--------|----------|--------|-------------------|---------------------|
| 0 | Préparation | À faire | | |
| 1 | Isoler le modèle | À faire | | |
| 2 | Première route API v1 | À faire | | |
| 3 | Codes HTTP et erreurs JSON | À faire | | |
| 4 | POST, PUT, DELETE | À faire | | |
| 5 | Validation et format d'erreur v1 | À faire | | |
| 6 | Pourquoi versionner (exercice) | À faire | | |
| 7 | Version 2 | À faire | | |
| 8 | Dépréciation de la v1 | À faire | | |
| 9 | Documentation | À faire | | |
| 10 | Facultatif | À faire | | |

---

## 2. Preuves de fonctionnement

Collez, pour chaque partie terminée, la commande `curl` utilisée et les premières lignes de la réponse (code de statut compris).

### Partie 2 — `GET /api/v1/commandes`

```
 curl -i http://localhost:8000/api/v1/commandes
HTTP/1.1 200 OK
Host: localhost:8000
Date: Wed, 16 Dec 2026 19:47:36 GMT
Connection: close
X-Powered-By: PHP/8.5.4
Set-Cookie: PHPSESSID=2515b4022475d949920b74731d6d8a6b; path=/; HttpOnly; SameSite=Lax
Expires: Thu, 19 Nov 1981 08:52:00 GMT
Cache-Control: no-store, no-cache, must-revalidate
Pragma: no-cache
Content-Type: application/json
Content-Length: 2263

[{"database_id":5,"id":"CMD-ADF93DA6AA","client_id":2,"client_nom":"Client D\u00e9monstration","client_email":"client@tianapetals.test","adresse_livraison":"Lot II M 24, Antananarivo (adresse de d\u00e9monstration)","mode_paiement":"cash","reference_paiement":null,"total":279.3,"statut":"en cours","livreur":"Marouane","created_at":"2026-12-09 19:10:31","articles":[{"produit_id":1,"nom":"Bouquet de lys","quantite":7,"prix_unitaire":39.9,"sous_total":279.3}]},{"database_id":4,"id":"CMD-10062F810B","client_id":2,"client_nom":"Client D\u00e9monstration","client_email":"client@tianapetals.test","adresse_livraison":"Lot II M 24, Antananarivo (adresse de d\u00e9monstration)","mode_paiement":"cash","reference_paiement":null,"total":32.45,"statut":"annul\u00e9","livreur":null,"created_at":"2026-12-09 19:02:26","articles":[{"produit_id":6,"nom":"Bouquet lys + rose + orchid\u00e9e","quantite":1,"prix_unitaire":32.45,"sous_total":32.45}]},{"database_id":3,"id":"CMD-A4EE2EE7A8","client_id":2,"client_nom":"Client D\u00e9monstration","client_email":"client@tianapetals.test","adresse_livraison":"Lot II M 24, Antananarivo (adresse de d\u00e9monstration)","mode_paiement":"mobile_money","reference_paiement":"gdg","total":79.82,"statut":"livr\u00e9","livreur":"Marouane","created_at":"2026-12-09 18:38:59","articles":[{"produit_id":1,"nom":"Bouquet de lys","quantite":1,"prix_unitaire":39.9,"sous_total":39.9},{"produit_id":2,"nom":"Bouquet de roses","quantite":1,"prix_unitaire":39.92,"sous_total":39.92}]},{"database_id":2,"id":"TP-DEMO-2026-002","client_id":2,"client_nom":"Client D\u00e9monstration","client_email":"client@tianapetals.test","adresse_livraison":"Lot II M 24, Antananarivo (adresse de d\u00e9monstration)","mode_paiement":"cash","reference_paiement":null,"total":43.45,"statut":"en attente","livreur":null,"created_at":"2026-12-08 06:27:51","articles":[]},{"database_id":1,"id":"TP-DEMO-2026-001","client_id":2,"client_nom":"Client D\u00e9monstration","client_email":"client@tianapetals.test","adresse_livraison":"Lot II M 24, Antananarivo (adresse de d\u00e9monstration)","mode_paiement":"mobile_money","reference_paiement":"DEMO-MM-001","total":82.99,"statut":"en cours","livreur":"Marouane","created_at":"2026-12-08 06:27:51","articles":[]}] 
```

### Partie 3 — 404 JSON

```
 curl -i http://localhost:8000/api/v1/commandes/99999
HTTP/1.1 404 Not Found
Host: localhost:8000
Date: Wed, 16 Dec 2026 19:48:13 GMT
Connection: close
X-Powered-By: PHP/8.5.4
Set-Cookie: PHPSESSID=32eb71c4a34e024bf74786972ccf2509; path=/; HttpOnly; SameSite=Lax
Expires: Thu, 19 Nov 1981 08:52:00 GMT
Cache-Control: no-store, no-cache, must-revalidate
Pragma: no-cache
Content-Type: application/json
Content-Length: 33

{"erreur":"Commande introuvable"} 

```

```
 curl -i http://localhost:8000/api/v1/inconnu   curl -i http://localhost:8000/api/v1/inconnu             
HTTP/1.1 404 Not Found
Host: localhost:8000
Date: Wed, 16 Dec 2026 19:48:50 GMT
Connection: close
X-Powered-By: PHP/8.5.4
Set-Cookie: PHPSESSID=2ea73abbf4d18ff7b78f37859b4b635d; path=/; HttpOnly; SameSite=Lax
Expires: Thu, 19 Nov 1981 08:52:00 GMT
Cache-Control: no-store, no-cache, must-revalidate
Pragma: no-cache
Content-Type: application/json
Content-Length: 30

{"erreur":"Route introuvable"} 
```


### Partie 4 — POST / PUT / DELETE

```bash
#Création
 curl -i -X POST http://localhost:8000/api/v1/commandes   -H "Content-Type: appli
cation/json"   -d '{"client_id":2,"mode_paiement":"cash","articles":[{"produit_id":1,"quantite":1}]}'
HTTP/1.1 201 Created
Host: localhost:8000
Date: Wed, 16 Dec 2026 19:59:48 GMT
Connection: close
X-Powered-By: PHP/8.5.4
Set-Cookie: PHPSESSID=1aaa608e28244fe464e30ebd64d627b8; path=/; HttpOnly; SameSite=Lax
Expires: Thu, 19 Nov 1981 08:52:00 GMT
Cache-Control: no-store, no-cache, must-revalidate
Pragma: no-cache
Location: /api/v1/commandes/CMD-4228F5B741
Content-Type: application/json
Content-Length: 454

{"database_id":7,"id":"CMD-4228F5B741","client_id":2,"client_nom":"Client D\u00e9monstration","client_email":"client@tianapetals.test","adresse_livraison":"Lot II M 24, Antananarivo (adresse de d\u00e9monstration)","mode_paiement":"cash","reference_paiement":null,"total":39.9,"statut":"en attente","livreur":null,"created_at":"2026-12-16 19:59:48","articles":[{"produit_id":1,"nom":"Bouquet de lys","quantite":1,"prix_unitaire":39.9,"sous_total":39.9}]} 
```

```bash
# Modification
lavi@lavi-HP-ZBook-15-G2:~/Documents/S5/Web-ral a/Flight/Bnm/Fleur/fleurs-test$ curl -i -X PUT http://localhost:8000/api/v1/commandes/CMD-4228F5B741 \
  -H "Content-Type: application/json" \
  -d '{"statut":"en cours","livreur":"Marouane"}'
HTTP/1.1 200 OK
Host: localhost:8000
Date: Wed, 16 Dec 2026 20:02:43 GMT
Connection: close
X-Powered-By: PHP/8.5.4
Set-Cookie: PHPSESSID=b975e27a1cfcbb297b832e3313561726; path=/; HttpOnly; SameSite=Lax
Expires: Thu, 19 Nov 1981 08:52:00 GMT
Cache-Control: no-store, no-cache, must-revalidate
Pragma: no-cache
Content-Type: application/json
Content-Length: 458

{"database_id":7,"id":"CMD-4228F5B741","client_id":2,"client_nom":"Client D\u00e9monstration","client_email":"client@tianapetals.test","adresse_livraison":"Lot II M 24, Antananarivo (adresse de d\u00e9monstration)","mode_paiement":"cash","reference_paiement":null,"total":39.9,"statut":"en cours","livreur":"Marouane","created_at":"2026-12-16 19:59:48","articles":[{"produit_id":1,"nom":"Bouquet de lys","quantite":1,"prix_unitaire":39.9,"sous_total":39.9}]}lavi@lavi-HP-ZBook-15-G2:~/Documents/S5/Web-ral a/Flight/Bnm/Fleur/fleurs-test$ 

```

```bash
#Suppression
lavi@lavi-HP-ZBook-15-G2:~/Documents/S5/Web-ral a/Flight/Bnm/Fleur/fleurs-test$ curl -i -X DELETE http://localhost:8000/api/v1/commandes/CMD-4228F5B741 # 204, sans corps
HTTP/1.1 204 No Content
Host: localhost:8000
Date: Wed, 16 Dec 2026 20:03:31 GMT
Connection: close
X-Powered-By: PHP/8.5.4
Set-Cookie: PHPSESSID=e9a981559b5f7adb0aae2c10ae675495; path=/; HttpOnly; SameSite=Lax
Expires: Thu, 19 Nov 1981 08:52:00 GMT
Cache-Control: no-store, no-cache, must-revalidate
Pragma: no-cache
Content-type: text/html; charset=UTF-8

lavi@lavi-HP-ZBook-15-G2:~/Documents/S5/Web-ral a/Flight/Bnm/Fleur/fleurs-test$ 


```




### Partie 5 — Validation (400)

```
lavi@lavi-HP-ZBook-15-G2:~/Documents/S5/Web-ral a/Flight/Bnm/Fleur/fleurs-test$ curl -i -X POST http://localhost:8000/api/v1/commandes \
  -H "Content-Type: application/json" -d '{"client":"","montant":-5}'
HTTP/1.1 400 Bad Request
Host: localhost:8000
Date: Wed, 16 Dec 2026 20:04:04 GMT
Connection: close
X-Powered-By: PHP/8.5.4
Set-Cookie: PHPSESSID=a753fafbb93935576206dfb5fe4a6dda; path=/; HttpOnly; SameSite=Lax
Expires: Thu, 19 Nov 1981 08:52:00 GMT
Cache-Control: no-store, no-cache, must-revalidate
Pragma: no-cache
Content-Type: application/json
Content-Length: 166

{"erreur":"Donn\u00e9es invalides","details":{"client_id":"entier positif attendu","mode_paiement":"valeur attendue : mobile_money ou cash","articles":"obligatoire"}}lavi@lavi-HP-ZBook-15-G2:~/Documents/S5/Web-ral a/Flight/Bnm/Fleur/fleurs-test$ 


```

### Partie 7 — Liste v2 avec pagination et filtre

```
 curl -s -G http://localhost:8000/api/v2/commandes \
  --data-urlencode "page=1" \
  --data-urlencode "limite=5" \
  --data-urlencode "statut=en cours"
{"data":[{"id":"CMD-ADF93DA6AA","client":"Client D\u00e9monstration","montant":{"valeur":279.3,"devise":"MGA"},"statut":"en cours","date_commande":"2026-12-09 19:10:31"},{"id":"TP-DEMO-2026-001","client":"Client D\u00e9monstration","montant":{"valeur":82.99,"devise":"MGA"},"statut":"en cours","date_commande":"2026-12-08 06:27:51"}],"meta":{"page":1,"limite":5,"total":2}}
```

### Partie 8 — En-têtes de dépréciation sur la v1

```
(commande + en-têtes reçus)
```

---

## 3. Exercice de la partie 6 : classement des changements

| # | Changement | Compatible ou cassant | Justification (1 phrase) |
|---|------------|-----------------------|--------------------------|
| 1 | Ajouter le champ `email` | Compatible | Un client existant peut ignorer ce nouveau champ|
| 2 | Renommer `date_cmd` en `date_commande` | cassant | un client qui recherche date_cmd ne trouvera plus rien si le nom de la colonne est renommée |
| 3 | Passer `montant` à un objet `{valeur, devise}` | cassant | car le type a changé, un client qui attend un nombre recevra désormais un objet donc le traitement antérieur n'est plus compatible |
| 4 | Ajouter le paramètre facultatif `?statut=` | Compatible | Uniquement si le paramètre est facultatif car le client peut juste ignorer ce nouveau paramètre|
| 5 | Entourer la liste d'un objet `{ "data": [...] }` | cassant | un client qui attend un tableau json a la racine recevra un objet contenant data ce qui nécessite d'adapter le traitement|
| 6 | Renvoyer 404 au lieu d'une liste vide | cassant | Un client qui attend code HTTP 200 et une liste vide devra gérer le nouveau code 404 |

---

## 4. Questions de réflexion

**Partie 2 — Que renvoie l'API quand la table est vide ? Est-ce du JSON valide ?**

L'api renvoie un tableau de JSON vide, c'est un JSON valide

**Partie 7 — Pourquoi n'est-il pas nécessaire de dupliquer le SQL entre la v1 et la v2 ?**

Car v1 et v2 utilisent les mêmes modèles pour accèder aux commandes

**Partie 7 — Où modifier le code si une nouvelle règle de validation apparaît ? Combien de fichiers sont concernés ?**

La règle de validation se modifie dans le modèle, donc un seul fichier concerné le modèle en question

**Partie 7 — Quel changement du cahier aurait pu être ajouté à la v1 sans la casser ? Pourquoi ne l'a-t-on pas fait ?**

L'ajout du paramètre facultatif ?statut=; cela a été géré dans la V2

---
## 5. Test de non-régression de la v1

| Appel testé | Réponse identique avant/après la v2 ? (oui/non) | Si non, correction apportée |
|-------------|-----------------------------------------------|-----------------------------|
| Liste | Non au premier essai, puis oui | Erreur 500 `Class "CommandePresenterV1" not found` : le fichier du présentateur n'était pas chargé. Correction : ajout du `require_once` de `CommandePresenterV1.php` dans `config/bootstrap.php`. Ensuite `diff` vide. |
| Un élément | Non au premier essai, puis oui | Même cause (500, classe introuvable), même correction. Testé par id (`/commandes/4`) et par référence (`/commandes/CMD-10062F810B`). |
| Élément inexistant (404) | Oui | Aucune. Corps `{"erreur":"Commande introuvable"}` et code 404 identiques. La route inconnue (`/api/v1/inconnu`) est aussi identique. |
| Création | Oui (cas d'erreur) | Aucune. JSON invalide, données invalides et client inconnu renvoient les mêmes 400 avant et après. |
| Validation (400) | Oui | Aucune. POST avec `{"client_id":"x"}` et PUT avec un statut invalide renvoient le même corps et le même code. |
| Suppression | Oui (cas d'erreur) | Aucune. `DELETE` d'une commande inexistante renvoie le même 404. |
---

## 6. Difficultés rencontrées

| Partie | Difficulté | Solution trouvée (ou question restée ouverte) |
|--------|------------|-----------------------------------------------|
| 6 | Différenciation entre cassant et compatible|  Demande à claude la différence entre les deux|
| 7 | Logique du presenter| Demande à un ami |

---

## 7. Usage de l'IA

L'IA est autorisée. Notez chaque usage significatif.

| Partie | Outil utilisé | Demande formulée (résumé) | Réponse utilisée telle quelle, adaptée ou rejetée ? | Vérification faite (test, lecture, curl) |
|--------|---------------|---------------------------|------------------------------------------------------|-------------------------------------------|
| Partie2|Claude |Donne moi la fonction lire (contexte déja instauré) | utilisé telle quelle | avec le curl ci dessous que le tp dit de faire|
| Partie4|Claude |Creation des fonctions crud |adaptée |le curl ci dessous que le tp dit de faire |
| Partie5|Claude |Creation de la méthode commune valider |adaptée |avec le curl ci dessous que le tp dit de faire |
| Partie6|Claude |Explique moi la différence entre une fonctionnalité cassante et compatible lors de l'ajout d'une nouvelle version d'un api |prise telle quelle |test de modifications du code |
| Partie7|Claude |Génération des test_v(1,2) et les commandes ref |adaptée |en executant les commandes de comparaison|
| Partie8|Claude |Création de deprecationMiddleware |prise telle quelle |curl que le tp dit de faire|



Question : citez une proposition de l'IA que vous avez dû corriger, et expliquez l'erreur.

Sur la partie 4 lors de la création des méthodes POST, PUT, DELETE; il a donné du code qui ne suit pas la hierarchie syntaxe ,convention
J'ai du modifier nom de variables, architecture

---

## 8. Répartition du travail dans le binôme

| Membre | Parties principalement réalisées | Parties relues ou testées pour l'autre |
|--------|----------------------------------|----------------------------------------|
| 1 |1-8 | 6-7-8|
| 2| 9-10| 9-10|

---

## 9. Bilan

**Trois notions retenues :**

1. Presenter : sers a renvoyer une réponse sous plusieurs formes différentes
2. Test de différenciation entre deux versions d'api
3. Middleware : Un code qui s'execute avant le controlleur, ici il sert à avertir que la v1 est obsolète

**Une chose à améliorer dans votre API si vous aviez deux heures de plus :**

Authentification de l'api


