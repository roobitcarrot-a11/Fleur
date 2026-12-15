# Comprendre le code de Tiana Petals

Ce guide présente l’organisation actuelle du projet et le trajet d’une requête,
depuis l’adresse saisie dans le navigateur jusqu’au contrôleur, au modèle et à la
réponse. Il s’adresse à une personne qui connaît un peu PHP mais débute avec
FlightPHP.

Les chemins cités dans ce document sont relatifs au dossier `fleurs-test/`.

## 1. L’application en une minute

Tiana Petals est une boutique PHP qui utilise :

- **FlightPHP** pour associer les URL à des méthodes PHP, gérer la réponse et
  rendre les vues ;
- **PDO et SQLite** pour lire et écrire les comptes, produits et commandes ;
- **des sessions PHP** pour retenir l’utilisateur connecté, le panier et les
  messages entre deux requêtes ;
- **HTML, CSS et JavaScript** pour l’interface dans le navigateur.

Le parcours principal est :

```text
Navigateur
   │ requête HTTP, par exemple GET /produits/3
   ▼
public/index.php
   ├── config/bootstrap.php       Démarre l’application
   ├── config/routes.php          Enregistre les routes du site
   ├── app/api/routes.php         Enregistre aussi les routes de l’API
   ▼
Flight::start()                   Cherche la route correspondante
   ▼
Contrôleur                        Vérifie les entrées et les droits
   ▼
Modèle ─────────────────────────► SQLite ou session
   │
   ▼
Vue PHP ────────────────────────► HTML (ou réponse JSON pour l’API)
   │
   ▼
Navigateur
```

Le navigateur ne choisit pas directement une classe PHP : il demande une URL.
Flight recherche cette URL dans les routes déclarées et appelle le contrôleur
associé.

## 2. Quelques notions utiles

| Terme | En termes simples |
|---|---|
| **Route** | Règle qui associe une méthode HTTP et une URL à un traitement. |
| **Contrôleur** | Reçoit une action demandée, vérifie les données et orchestre le travail. |
| **Modèle** | Contient les accès aux données et les opérations sur celles-ci. |
| **Vue** | Fichier PHP qui construit le HTML à afficher. |
| **Session** | Données conservées côté serveur entre les requêtes d’un navigateur. |
| **PDO** | Interface PHP utilisée pour envoyer des requêtes SQL à SQLite. |
| **Jeton CSRF** | Valeur cachée dans un formulaire pour vérifier qu’un POST vient bien du site. |
| **Flight::group()** | Permet de donner un préfixe commun à plusieurs routes. |

Flight est ici un **micro-framework** : il fournit principalement le routeur et
les fonctions de réponse/rendu. Les règles métier sont écrites dans les
contrôleurs et modèles du projet.

## 3. Organisation des dossiers

```text
fleurs-test/
├── public/
│   ├── index.php                 Point d’entrée HTTP
│   ├── css/style.css             Styles
│   ├── js/app.js                 Interactions du navigateur
│   └── uploads/produits/         Images envoyées pour les produits
├── config/
│   ├── app.php                   Paramètres généraux et chemins
│   ├── bootstrap.php             Initialisation de Flight, PHP et des classes
│   ├── database.php              Ouverture de la base SQLite
│   └── routes.php                Routes de l’application web
├── app/
│   ├── controllers/              Contrôleurs du site
│   ├── models/                   Accès aux données et opérations métier
│   ├── services/                 Services partagés
│   ├── views/                    Pages HTML rendues par PHP
│   └── api/
│       ├── routes.php            Routes de l’API
│       ├── Reponse.php           Aide pour les réponses JSON
│       ├── DeprecationMiddleware.php
│       ├── v1/                   Contrôleur API v1 des commandes
│       └── v2/                   Fichiers réservés à une future API v2
├── database/
│   ├── petal.db                  Base utilisée par l’application
│   └── sql/                      Schéma, seed et scripts de migration
├── data/                         Anciens fichiers JSON encore utilisés en repli
├── vendor/                       FlightPHP et dépendances Composer
├── composer.json                 Dépendances PHP
└── README.md                     Installation et informations pratiques
```

Les noms SQL sont au singulier dans le schéma actuel : `utilisateur`,
`commande`, `commande_article`, `produit`, etc.

## 4. Comment une requête démarre

### 4.1 `public/index.php` : le point d’entrée

Le serveur web publie le dossier `public/`. Les demandes qui ne désignent pas un
fichier statique sont dirigées vers `public/index.php`.

Ce fichier :

1. charge `config/bootstrap.php` ;
2. charge `app/api/routes.php` ;
3. appelle `Flight::start()`.

`Flight::start()` démarre le routeur. Il compare le chemin et la méthode HTTP
reçus, par exemple `GET /connexion`, aux routes déjà enregistrées, puis appelle
la méthode correspondante.

### 4.2 `config/bootstrap.php` : la préparation

Avant le démarrage du routeur, le bootstrap :

1. charge `vendor/autoload.php`, qui rend Flight disponible ;
2. lit `config/app.php` et `config/database.php` ;
3. configure les options du cookie de session, active le mode strict et appelle
   `session_start()` ;
4. charge manuellement les modèles, services, contrôleurs et le contrôleur API
   v1 ;
5. enregistre la connexion PDO et la configuration dans Flight avec
   `Flight::set('pdo', ...)` et `Flight::set('config', ...)` ;
6. active la restriction du moteur de vues ;
7. construit les contrôleurs du site ;
8. charge la closure de `config/routes.php` et l’appelle avec ces contrôleurs.

Les classes du projet ne sont pas déclarées dans un autoload PSR-4 de
`composer.json` : elles sont donc incluses par les `require_once` du bootstrap.
Quand une nouvelle classe applicative est créée, il faut actuellement penser à
l’ajouter à cette liste.

### 4.3 Session et cookie

Le bootstrap configure un cookie de session `HttpOnly`, `SameSite=Lax` et
`Secure` lorsque la requête est HTTPS. PHP envoie un identifiant de session dans
le cookie ; les données du panier et de connexion restent côté serveur dans
`$_SESSION`.

Le cookie ne contient donc pas lui-même les données du compte ou du panier.
Les contrôleurs utilisent notamment :

- `$_SESSION['client']` pour l’utilisateur connecté ;
- `$_SESSION['panier']` pour le panier ;
- `$_SESSION['csrf_token']` pour les formulaires ;
- `$_SESSION['flash']` et `$_SESSION['old_input']` pour les messages et la
  saisie restaurée après une redirection.

Les options de session sont dans le bootstrap, et leur usage est réparti dans
les contrôleurs et les modèles concernés.

## 5. La configuration et la base de données

### 5.1 `config/app.php`

Ce fichier retourne un tableau PHP. Il contient le nom affiché du site, quelques
paramètres configurables par variables d’environnement et les chemins de
dossiers/fichiers utilisés par le code.

Paramètres notables :

- `APP_BASE_URL` : URL de base utilisée pour construire les liens de
  vérification et de réinitialisation ;
- `MAIL_FROM` : adresse expéditrice des e-mails ;
- `LOW_STOCK_THRESHOLD` : seuil d’alerte de stock ;
- `ORDER_OVERDUE_HOURS` : délai avant qu’une commande en attente soit signalée
  comme en retard.

### 5.2 `config/database.php`

Ce fichier ouvre `database/petal.db` au moyen de PDO et retourne la connexion.
Il configure les erreurs SQL en exceptions, le résultat des lectures en tableaux
associatifs et les clés étrangères SQLite.

**Il n’exécute pas le schéma et ne charge pas les données de démonstration.**
Si la base ou les tables ne sont pas préparées, il faut exécuter manuellement
les scripts SQL appropriés. Le fichier `README.md` documente la procédure et
les migrations.

Les modèles reçoivent normalement cette connexion PDO depuis leur contrôleur.
L’API v1 la récupère dans `$GLOBALS['tiana_petals_pdo']`.

### 5.3 Schéma, seed et migrations

- `database/sql/Schema.sql` définit les principales tables et données de
  référence.
- `database/sql/seed.sql` ajoute les données de démonstration.
- Les fichiers `database/sql/migration_*.sql`, `20261211-*.sql` et les scripts
  des sous-dossiers complètent ou mettent à niveau certaines bases existantes.

Les scripts de migration ne sont pas exécutés automatiquement par le
bootstrap. Il faut suivre le `README.md`, faire une sauvegarde avant une
migration et ne pas appliquer à l’aveugle un script de mise à niveau sur une
base qui n’est pas dans l’état attendu.

Le schéma couvre principalement :

- **utilisateur, rôle et client** : identité, type de compte et profil client ;
- **préférences** : langue et notifications ;
- **vérifications et réinitialisations** : empreintes de jetons, expiration et
  utilisation ;
- **catégories et produits** : prix, promotion, stock, image et archivage ;
- **historique produit** : instantanés des actions sur les produits ;
- **commandes et lignes** : client, livraison, statut, paiement et prix figé
  dans chaque ligne ;
- **historique de statut** : chaque étape d’une commande ;
- **audit** : les tables du journal sont ajoutées par le script
  `database/sql/20261211-audit.sql`, et non par le seul `Schema.sql`.

Une clé étrangère relie deux tables. Les options `ON DELETE` déterminent ce qui
arrive aux données liées lors d’une suppression : blocage, cascade ou mise à
`NULL`, selon la relation.

## 6. Les routes Flight

### 6.1 Comment lire une route

Exemple :

```php
Flight::route('GET /connexion', [$clientController, 'loginForm']);
```

Cela signifie : lorsque le navigateur envoie une requête HTTP `GET` à
`/connexion`, Flight appelle la méthode `loginForm()` de `$clientController`.

Un formulaire utilise généralement une route `GET` pour afficher la page et une
route `POST` pour traiter les données. Le code `@id` dans un chemin représente
un segment variable : `/produits/@id` peut appeler le contrôleur avec l’id de
l’URL.

### 6.2 `config/routes.php` : routes du site

Le fichier retourne une fonction. Le bootstrap lui passe les contrôleurs, et la
fonction enregistre les routes avec `Flight::route()`.

Les groupes regroupent les chemins :

```php
Flight::group('/panier', function () {
    Flight::route('POST /ajouter', ...);
});
```

La route obtenue est `POST /panier/ajouter`. Un groupe de routes est un
préfixe d’URL ; il ne remplace pas les vérifications de droits dans le
contrôleur.

Principales routes web :

| Fonction | Routes |
|---|---|
| Catalogue et détail | `GET /`, `GET /produits/@id` |
| Connexion et inscription | `GET/POST /connexion`, `GET/POST /inscription`, `POST /deconnexion` |
| Préférences | `GET/POST /preferences` |
| Vérification d’e-mail | `GET /verification-email`, `POST /verification-email/renvoyer`, `GET /verifier-email` |
| Mot de passe oublié | `GET/POST /mot-de-passe-oublie`, `GET/POST /reinitialiser-mot-de-passe` |
| Compte et profil | `GET/POST /compte`, `GET/POST /profil`, `POST /profil/email` |
| Panier | `GET /panier`, `POST /panier/ajouter`, `/panier/modifier`, `/panier/supprimer` |
| Commande client | `GET/POST /commande`, `POST /commande/achat` |
| Administration | `/admin`, `/admin/commandes`, `/admin/produits`, `/admin/clients`, `/admin/acces`, `/admin/journal` |
| Corbeille produits | `GET /admin/corbeille`, puis POST pour restaurer ou supprimer définitivement |

Les détails complets des méthodes appelées sont visibles dans
`config/routes.php`. Les routes POST sont normalement contrôlées par un jeton
CSRF dans le contrôleur.

### 6.3 Routes de l’API

`app/api/routes.php` ajoute ces routes avant `Flight::start()` :

| Méthode | URL | Traitement |
|---|---|---|
| GET | `/api/v1/commandes` | `CommandeControllerV1::lister()` |
| GET | `/api/v1/commandes/@id` | `CommandeControllerV1::lire($id)` |

Le préfixe `/api/v1` vient de `Flight::group('/api/v1', ...)`. Le contrôleur
utilise `OrderModel`, puis `Reponse` pour renvoyer du JSON avec un statut HTTP.

**État et limites de l’API dans le code actuel :**

- Les deux routes sont en lecture seule et aucune vérification d’authentification
  ou de rôle n’est faite dans ce contrôleur.
- `OrderModel::loadOrders()` peut renvoyer des informations détaillées de
  commande et les combine avec les commandes historiques de `data/commandes.json`.
- `OrderModel::listAll()` ne filtre pas ses paramètres : cette API renvoie donc
  la liste complète disponible dans cette méthode.
- Les fichiers de v2, les presenters v1/v2 et `DeprecationMiddleware.php` sont
  vides actuellement. Ils ne constituent pas une API v2 ou un middleware actif.

En conséquence, ne pas considérer l’API v1 comme une interface privée ou
protégée tant qu’un contrôle d’accès adapté n’a pas été ajouté.

## 7. Les contrôleurs

Les contrôleurs sont dans `app/controllers/`. Ils héritent de
`BaseController`, sauf que les classes API ont leur propre structure.

### `BaseController`

C’est le socle partagé par les contrôleurs du site. Il fournit notamment :

- `renderPage()` : prépare les données communes et affiche la vue dans le layout ;
- `csrfToken()` et `requireCsrf()` : crée et vérifie le jeton des formulaires ;
- `requireClient()`, `requireOrderStaff()`, `requireOrderManager()`,
  `requireManager()` et `requireAdmin()` : vérifie la connexion et les rôles ;
- `authenticatedIdentity()` : relit l’utilisateur et son rôle dans SQLite au
  lieu de faire confiance uniquement aux valeurs de session ;
- `setFlash()` et `consumeOldInput()` : messages et valeurs de formulaire ;
- `postString()`, `postPositiveInteger()` et `queryString()` : lecture
  contrôlée des entrées ;
- `sendJsonResponse()` : réponse JSON destinée aux formulaires asynchrones.

`requireCsrf()` vérifie aussi l’identifiant `_request_id` envoyé par le
navigateur. Une requête déjà traitée avec le même identifiant est refusée pour
limiter les doublons en cas de nouvelle tentative réseau.

### `CatalogueController`

Affiche la liste des produits et les détails d’un produit. Il lit les filtres
de l’URL, demande les données à `ProductModel` et passe les résultats aux vues
`catalogue.php` ou `produit_detail.php`.

### `ClientController`

Regroupe le parcours client :

- inscription et connexion ;
- validation et changement d’adresse e-mail ;
- demande et traitement d’une réinitialisation de mot de passe ;
- préférences ;
- compte, profil et historique de commandes ;
- panier, achat direct et confirmation de commande.

Le contrôleur valide les champs et délègue le stockage aux modèles. Lors de la
connexion, il vérifie le hash du mot de passe, renouvelle l’identifiant de
session et n’autorise pas un compte client dont l’adresse e-mail n’a pas été
vérifiée.

### `AdminController`

Gère le tableau de bord, les commandes, les produits, la corbeille et le journal
d’audit. Il vérifie les rôles avant chaque opération, valide les champs et
demande aux modèles de faire les lectures et écritures.

Le tri, la recherche et la pagination de certaines listes sont faits sur les
tableaux PHP récupérés par le modèle, et pas tous directement dans SQL.

### `ClientManagementController`

Gère la liste, la fiche, la création, la modification et la suppression de
clients. Il contrôle le rôle gestionnaire, les données soumises et les
commandes liées avant une suppression.

### `AdminAccessController`

Réservé aux administrateurs : liste les comptes internes, crée des comptes et
change des rôles. Le contrôleur empêche notamment de retirer son propre rôle
administrateur et de retirer le rôle au dernier administrateur.

### Contrôleur API

`app/api/v1/CommandeControllerV1.php` sert les deux GET de l’API v1. Il appelle
`OrderModel` et délègue la mise en forme HTTP à `Reponse`.

## 8. Les modèles et les données

Les modèles sont dans `app/models/`. Ils séparent les opérations de données du
code qui construit les pages.

### `UserModel`

Lit et modifie les comptes, retrouve les clients, crée un compte avec son rôle
client et prépare les données utilisateur. La création d’un compte client
enregistre aussi sa relation dans la table `client`.

### `ProductModel`

Liste, recherche, crée, modifie et retire des produits. Il calcule le prix après
promotion, vérifie le stock lors d’une vente et conserve un instantané
d’historique pour les actions produit. Il gère aussi la restauration et la
suppression définitive.

### `OrderModel`

Crée et lit les commandes, fournit les lignes d’historique et met à jour les
statuts. La création enregistre le client, le paiement, les lignes et les prix
unitaires copiés au moment de la commande. Elle travaille avec une transaction
PDO afin que les opérations liées soient validées ou annulées ensemble.

Lors d’une annulation, le modèle remet le stock en cohérence avec les lignes.
Lors d’une réactivation, il vérifie de nouveau le stock. Les statuts sont
stockés avec des codes en base, puis traduits en libellés lisibles dans les
données envoyées aux vues.

**Point à vérifier avant d’utiliser la saisie de commande par le staff :**
`AdminController::createOrder()` modifie le stock du produit avant d’appeler
`OrderModel::create()`, lequel décrémente lui aussi le stock pour chaque ligne.
Le stock risque donc d’être retiré deux fois lors de cette action. Il s’agit
d’un comportement actuel du code à corriger/tester, pas du fonctionnement
attendu pour une commande.

**Compatibilité JSON encore présente :** le modèle prend un chemin vers
`data/commandes.json`. La lecture combine les commandes SQLite avec les
anciennes commandes JSON ; dans certains cas, une mise à jour de statut peut
aussi se rabattre sur le fichier JSON. Les anciens fichiers ne sont donc pas
entièrement ignorés.

### `CartModel`

Le panier est stocké dans `$_SESSION['panier']`, et non dans une table SQLite.
`CartModel` ajoute, modifie, retire et vide les articles. Il nettoie les données
de session lues et limite la quantité par produit à 99.

### `UserPreferenceModel`

Lit et enregistre la langue (`fr` ou `en`) et l’activation des notifications.
Les préférences enregistrées dans SQLite suivent le compte entre les sessions.

### `PasswordResetModel`

Crée des jetons de réinitialisation à usage unique, conserve leur empreinte
SHA-256 plutôt que le jeton en clair, vérifie leur expiration et limite le
nombre de demandes. Après une réinitialisation réussie, il consomme le jeton
dans une transaction.

### `EmailVerificationModel`

Gère les jetons de vérification d’adresse et de changement d’adresse. Les jetons
sont aléatoires, enregistrés sous forme d’empreinte, expirent après 24 heures et
sont invalidés après usage. Le modèle limite les renvois.

### `AuditLogModel`

Enregistre les actions dans la base et fournit les recherches paginées et
filtrées du journal. Les contrôleurs l’utilisent pour les opérations sensibles.

## 9. Services partagés

### `JsonStore`

Ancien stockage de listes JSON, conservé pour la compatibilité des données de
commandes. Il verrouille le fichier pendant la lecture/écriture afin d’éviter
que deux mises à jour concurrentes écrasent le même contenu.

### `Translator`

Déclare la fonction `t('clé')`, utilisée pour obtenir les libellés français ou
anglais chargés dans l’application. Le dictionnaire est partiel : toutes les
phrases du site ne sont pas nécessairement traduites.

## 10. Les vues, le CSS et le JavaScript

### Vues et layout

Chaque fichier de `app/views/` représente une partie de l’interface : catalogue,
connexion, panier, commande, profil ou écrans d’administration.

Le contrôleur appelle `BaseController::renderPage()`. Cette méthode :

1. récupère les préférences et prépare un jeton CSRF ;
2. rend la vue demandée avec `Flight::view()->fetch()` ;
3. transmet son HTML au layout `layout.php` ;
4. appelle `Flight::render('layout', ...)` pour produire la page complète.

Le layout contient la navigation, le contenu de la page, les messages
temporaires, l’état réseau, la feuille CSS et le script JavaScript. Les vues
échappent les valeurs dynamiques avec `htmlspecialchars()` pour éviter
d’interpréter une valeur utilisateur comme du HTML.

### `public/css/style.css`

Contient la présentation visuelle : mise en page, navigation, cartes, tableaux,
formulaires, messages, éléments d’administration et règles adaptées aux petits
écrans.

### `public/js/app.js`

Améliore l’utilisation des formulaires et des pages :

- affiche les messages temporaires ;
- désactive les boutons pendant l’envoi ;
- donne un identifiant à usage unique à une soumission POST ;
- affiche l’état hors ligne et permet de réessayer après une erreur réseau ;
- envoie certains formulaires d’administration en AJAX ;
- rafraîchit une partie de la page après une modification ;
- gère les filtres avec un court délai et le bouton « retour » du navigateur.

La validation JavaScript facilite l’utilisation, mais les contrôleurs doivent
et font aussi des validations côté serveur : le navigateur ne constitue pas une
barrière de sécurité.

## 11. Exemple : afficher un produit

Pour `GET /produits/3` :

1. le serveur transmet la demande à `public/index.php` ;
2. le bootstrap initialise la session, PDO, les classes et les routes ;
3. Flight trouve `GET /produits/@id` dans `config/routes.php` ;
4. Flight appelle `CatalogueController::show('3')` ;
5. le contrôleur valide l’id et demande le produit à `ProductModel` ;
6. le modèle fait une requête préparée dans SQLite ;
7. le contrôleur rend `produit_detail.php` avec les informations du produit ;
8. `BaseController` insère cette vue dans `layout.php` ;
9. Flight envoie la page HTML au navigateur.

Si l’id ne correspond pas à un produit actif, le contrôleur prépare une réponse
404 et affiche l’état « produit introuvable ».

## 12. Exemple : passer une commande

1. Le client ajoute des produits au panier ; les identifiants et quantités sont
   placés dans la session.
2. `GET /commande` vérifie que le compte connecté a le rôle client et affiche
   le récapitulatif.
3. Le formulaire envoie `POST /commande`, avec le jeton CSRF et les données de
   paiement.
4. `ClientController` revérifie le jeton, les droits, le contenu du panier, le
   mode de paiement et l’adresse.
5. `OrderModel` crée la commande et ses lignes avec PDO ; les prix des lignes
   sont des instantanés du prix au moment de l’achat.
6. Les changements de stock, la commande et ses historiques sont traités dans
   les transactions prévues par les modèles.
7. Le panier est vidé et un message de succès est conservé en session pour la
   page suivante.

## 13. Sécurité en place

- mots de passe stockés avec `password_hash()` et vérifiés avec
  `password_verify()` ;
- cookie de session `HttpOnly`, `SameSite=Lax`, et `Secure` sous HTTPS ;
- renouvellement de l’id de session lors de la connexion ;
- jeton CSRF sur les formulaires POST ;
- vérification des rôles côté contrôleur, avec relecture de l’identité depuis
  la base ;
- requêtes préparées pour les entrées SQL ;
- échappement HTML dans les vues ;
- vérification du type et de la taille des images téléversées ;
- jetons e-mail/réinitialisation enregistrés sous forme d’empreinte et
  consommés après usage ;
- transactions pour les écritures composées.

Un contrôle de visibilité dans la navigation n’est pas un contrôle d’accès :
les contrôleurs doivent vérifier les droits eux-mêmes, ce qui est fait avec les
méthodes de `BaseController`.

Les contrôles de rôles ne sont pas tous identiques : `requireOrderStaff()`
autorise `utilisateur`, `gestionnaire` et `admin` à consulter les commandes et
à en saisir une ; `requireOrderManager()` autorise uniquement
`gestionnaire` à modifier un statut ; `requireManager()` autorise
`gestionnaire` et `admin` pour les écrans de gestion concernés ; les
opérations sensibles de rôles et certaines suppressions exigent `admin`.
Pour connaître le droit exact d’une action, vérifier la méthode du contrôleur
et non seulement le menu qui l’affiche.

## 14. Points importants à retenir

1. **Composer charge Flight, pas toutes les classes du projet.** Les `require`
   du bootstrap chargent actuellement les contrôleurs, modèles et services.
2. **Ajouter une route ne crée pas son traitement.** Il faut une route, une
   méthode de contrôleur et, si nécessaire, une méthode de modèle ou une vue.
3. **La base n’est pas installée par `database.php`.** Ce fichier ouvre SQLite ;
   le schéma, les migrations et le seed sont des étapes SQL distinctes.
4. **Certaines listes sont chargées puis filtrées en PHP.** Pour un grand volume
   de données, il faudrait mesurer et éventuellement déplacer pagination et
   filtres dans SQL.
5. **Le stockage JSON de commandes est encore branché au modèle.** Les données
   SQLite et JSON peuvent toutes deux apparaître dans les résultats.
6. **L’API v1 est actuellement en lecture et sans contrôle d’accès.** Elle ne
   doit pas être considérée comme privée. La v2 et le middleware de dépréciation
   sont des fichiers vides, pas des fonctionnalités actives.
7. **Les commentaires et le README ne remplacent pas le code exécuté.** En cas
   de doute sur le comportement réel, suivre le trajet route → contrôleur →
   modèle → vue/JSON dans les fichiers actuels.
8. **La commande de démonstration a deux chemins de données possibles.** L’API
   et les pages qui utilisent `OrderModel` peuvent aussi lire les anciennes
   entrées de `data/commandes.json`, en plus de SQLite. Il faut vérifier ces
   fichiers si une commande semble ne pas venir de la base.
9. **La saisie de commande par le staff doit être validée en test.** Le stock
   est actuellement décrémenté dans deux endroits du parcours, comme expliqué
   dans la section `OrderModel`.

## 15. Par où commencer pour modifier le projet

| Si tu veux… | Commence par… |
|---|---|
| Ajouter une URL du site | `config/routes.php` |
| Ajouter une URL API | `app/api/routes.php` |
| Modifier une vérification d’accès ou un rendu commun | `app/controllers/BaseController.php` |
| Modifier une page ou une action utilisateur | Le contrôleur correspondant dans `app/controllers/` |
| Modifier les requêtes SQL d’un domaine | Le modèle correspondant dans `app/models/` |
| Modifier l’apparence ou le HTML | Le fichier concerné dans `app/views/`, puis `public/css/style.css` |
| Modifier les interactions dans le navigateur | `public/js/app.js` |
| Modifier la structure des tables | `database/sql/Schema.sql` et les migrations adaptées |
| Modifier les exemples de données | `database/sql/seed.sql` |

Après une modification, vérifier au minimum la syntaxe PHP des fichiers touchés
et parcourir le parcours concerné dans le navigateur.
