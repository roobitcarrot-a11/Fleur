# Explication complète du code — Tiana Petals (projet « Fleur »)

> Document de référence : il décrit le rôle de chaque fichier important, le fonctionnement interne de chaque classe et méthode, le schéma de la base, le parcours d’une requête et les mécanismes de sécurité.  
> Le code applicatif se trouve dans `fleurs-test/`. Le dossier `vendor/` contient la bibliothèque FlightPHP et l’autoloader Composer : ce n’est pas du code du projet, on ne l’explique donc pas ligne par ligne.

---

## Table des matières

1. [Vue d’ensemble](#1-vue-densemble)
2. [Cycle complet d’une requête](#2-cycle-complet-dune-requête)
3. [Point d’entrée et configuration](#3-point-dentrée-et-configuration)
4. [Base de données SQLite](#4-base-de-données-sqlite)
5. [BaseController : le socle commun](#5-basecontroller--le-socle-commun)
6. [Les modèles](#6-les-modèles)
7. [Les contrôleurs](#7-les-contrôleurs)
8. [Les vues](#8-les-vues)
9. [Le JavaScript `app.js`](#9-le-javascript-appjs)
10. [Le CSS](#10-le-css)
11. [Sécurité : ce qui est fait et comment](#11-sécurité--ce-qui-est-fait-et-comment)
12. [Parcours complets de bout en bout](#12-parcours-complets-de-bout-en-bout)
13. [Points d’attention, incohérences et code mort](#13-points-dattention-incohérences-et-code-mort)
14. [Fichiers annexes / historiques](#14-fichiers-annexes--historiques)

---

## 1. Vue d’ensemble

### 1.1 Stack technique

| Élément | Rôle |
|---|---|
| **PHP 8.2/8.3** | Langage serveur. Le code utilise `declare(strict_types=1)`, les types de retour, les propriétés promues, `match`, `readonly`, etc. |
| **FlightPHP 3.19** (`flightphp/core`) | Micro-framework : routage, requête/réponse, rendu de vues PHP, redirections, session HTTP. |
| **PDO + SQLite** | Accès à la base `petal.db`. Pas d’ORM : tout est en SQL préparé. |
| **HTML/CSS/JS natifs** | Interface. Aucun framework front (pas de React/Vue). `app.js` ajoute les formulaires AJAX, les toasts et le filtrage live. |
| **Composer** | Uniquement pour installer FlightPHP et fournir `vendor/autoload.php`. Les classes du projet ne sont **pas** autoloadées par Composer : elles sont `require` manuellement. |

### 1.2 Architecture logique

L’application suit une architecture proche de MVC, sans être un MVC strict :

```
Navigateur
   │
   ▼
public/index.php                 ← point d’entrée unique (front controller)
   │
   ▼
config/bootstrap.php             ← démarrage : autoload, config, PDO, session, classes, routes
   ├── config/app.php            ← nom de l’app + chemins absolus
   ├── config/database.php       ← connexion PDO SQLite + exécution du schéma
   └── config/routes.php         ← table de routage URL → méthode de contrôleur
   │
   ▼
Flight::start()                  ← analyse l’URL et appelle le contrôleur
   │
   ▼
app/controllers/*.php            ← orchestration : validation, sécurité, appels modèles, rendu
   │
   ├── app/models/*.php          ← SQL et règles métier (produits, commandes, comptes, panier)
   │
   ▼
app/views/*.php                  ← HTML PHP, échappement, formulaires
   │
   ▼
layout.php + CSS + JS            ← réponse HTML complète
```

### 1.3 Arborescence utile

```
fleurs-test/
├── public/
│   ├── index.php                 # point d’entrée
│   ├── css/style.css             # styles
│   ├── js/app.js                 # interactions front
│   └── uploads/produits/         # images produits téléversées
├── config/
│   ├── app.php                   # configuration générale + chemins
│   ├── bootstrap.php             # démarrage complet
│   ├── database.php              # PDO SQLite
│   └── routes.php                # toutes les routes
├── app/
│   ├── controllers/
│   │   ├── BaseController.php
│   │   ├── CatalogueController.php
│   │   ├── ClientController.php
│   │   ├── AdminController.php
│   │   ├── ClientManagementController.php
│   │   └── AdminAccessController.php
│   ├── models/
│   │   ├── UserModel.php
│   │   ├── ProductModel.php
│   │   ├── OrderModel.php
│   │   └── CartModel.php
│   └── views/
│       ├── layout.php
│       ├── catalogue.php, produit_detail.php, panier.php, commande.php,
│       │   connexion.php, inscription.php, profil.php
│       └── admin_*.php
├── database/
│   ├── Schema.sql                # création des tables + données de référence
│   └── seed.sql                  # données de démonstration
├── data/                         # anciens fichiers JSON (legacy, non utilisés)
├── petal.db                      # base SQLite réellement utilisée
├── composer.json
├── composer.lock
├── README.md
└── Flightphp-Avancement-20260712.md
```

### 1.4 Ce que fait l’application

- Catalogue public avec recherche, filtre par type, tri et pagination côté admin.
- Inscription/connexion client, profil, changement de mot de passe.
- Panier en session, achat direct, commande, historique personnel.
- Espace gestionnaire : tableau de bord, commandes, produits, clients.
- Espace administrateur : tout le gestionnaire + gestion des rôles + suppressions définitives.
- Rôles : `client`, `utilisateur` (traité comme client), `gestionnaire`, `admin`.
- Suppression « logique » (`deleted_at`) pour archiver, suppression physique réservée à l’admin.

---

## 2. Cycle complet d’une requête

Prenons `GET /produits/5`.

1. **Le serveur web** reçoit la requête. En développement : `php -S localhost:8000 -t public`. Toutes les URL sont servies par `public/index.php` (le serveur intégré route vers le fichier existant ou `index.php`).
2. `public/index.php` exécute `require config/bootstrap.php`.
3. `bootstrap.php` :
   - charge `vendor/autoload.php` (Composer + FlightPHP) ;
   - active le log d’erreurs Flight ;
   - charge `config/app.php` (tableau de configuration) ;
   - charge `config/database.php` (objet PDO) ;
   - configure et démarre la session PHP ;
   - `require` manuellement toutes les classes du projet ;
   - configure le moteur de vues Flight (`app/views`, restriction de chemin) ;
   - instancie les 5 contrôleurs avec `$config` et `$pdo` ;
   - charge `config/routes.php` qui retourne une closure, puis l’appelle pour enregistrer les routes ;
   - appelle `Flight::start()`.
4. `Flight::start()` analyse la méthode HTTP + l’URL. Il trouve la route `GET /produits/@id` et appelle `CatalogueController::show('5')`.
5. `CatalogueController::show()` :
   - valide `5` avec `filter_var(..., FILTER_VALIDATE_INT)` ;
   - appelle `ProductModel::findById(5)` ;
   - si le produit est introuvable : passe le statut HTTP à 404 ;
   - appelle `renderPage('produit_detail', ...)`.
6. `BaseController::renderPage()` :
   - génère/récupère le jeton CSRF ;
   - consomme le flash et les anciennes saisies ;
   - rend d’abord la vue enfant `produit_detail.php` avec `Flight::view()->fetch(...)`;
   - rend ensuite `layout.php` en lui passant le contenu déjà rendu, le client connecté, le nombre d’articles du panier, etc.
7. Flight envoie la réponse HTML au navigateur.
8. Le navigateur charge `/css/style.css`, `/js/app.js`, éventuellement les images et polices.

---

## 3. Point d’entrée et configuration

### 3.1 `public/index.php`

```php
<?php
declare(strict_types=1);
require dirname(__DIR__) . DIRECTORY_SEPARATOR . 'config' . DIRECTORY_SEPARATOR . 'bootstrap.php';
```

- `declare(strict_types=1)` : les types sont vérifiés strictement (pas de conversion implicite int↔string).
- `dirname(__DIR__)` remonte de `public/` vers `fleurs-test/`.
- `DIRECTORY_SEPARATOR` rend le code portable Windows/Linux.
- Ce fichier ne contient **que** le démarrage : tout le reste est dans `bootstrap.php`.

### 3.2 `config/app.php`

Retourne un tableau :

```php
'name' => 'Tiana Petals',
'paths' => [
    'root'             => racine du projet,
    'controllers'      => app/controllers,
    'services'         => app/services,      // dossier absent/non utilisé
    'views'            => app/views,
    'public'           => public,
    'product_uploads'  => public/uploads/produits,
],
```

- `name` est affiché dans le layout et le titre des pages.
- Les chemins sont **absolus**, ce qui évite les problèmes de répertoire courant.
- `product_uploads` sert à la fois à enregistrer et supprimer les images produits.
- `services` n’est pas utilisé dans l’état actuel du code.

### 3.3 `config/bootstrap.php`

C’est le chef d’orchestre. Dans l’ordre :

1. **Autoload Composer** : `require vendor/autoload.php`. Cela charge FlightPHP et les dépendances.
2. **Log des erreurs Flight** : `Flight::set('flight.log_errors', true)`.
3. **Configuration** : `$config = require app.php`.
4. **Base de données** : `$pdo = require database.php`.
5. **Session sécurisée** :
   ```php
   $cookieOptions = [
       'httponly' => true,       // inaccessible en JavaScript
       'samesite' => 'Lax',      // protection CSRF partielle
       'secure'   => HTTPS actif // cookie uniquement en HTTPS
   ];
   ini_set('session.use_strict_mode', '1'); // refuse les ID de session non générés par PHP
   session_set_cookie_params($cookieOptions);
   session_start();
   ```
6. **Chargement manuel des classes** :
   - `BaseController`
   - `UserModel`, `ProductModel`, `OrderModel`, `CartModel`
   - `CatalogueController`, `ClientController`, `AdminController`, `ClientManagementController`, `AdminAccessController`
   
   L’ordre compte : `BaseController` doit être chargée avant ses enfants, etc. C’est pour cela qu’il n’y a pas d’autoload PSR-4 pour le projet.
7. **Moteur de vues** :
   ```php
   Flight::view()->path = $config['paths']['views'];
   Flight::view()->restrictToPath = true;
   ```
   `restrictToPath` empêche de rendre un fichier en dehors du dossier des vues (protection contre l’inclusion arbitraire).
8. **Instanciation des contrôleurs** : chacun reçoit `$config` et `$pdo`. Chaque contrôleur crée ensuite ses modèles dans son constructeur.
9. **Routes** : `routes.php` retourne une closure qui reçoit les 5 contrôleurs, puis on l’appelle.
10. **`Flight::start()`** : dispatch final.

### 3.4 `config/database.php`

- Chemin de la base : `fleurs-test/petal.db` (racine du projet, pas `database/petal.db`).
- Vérifie que le dossier est accessible en écriture, sinon `RuntimeException`.
- Utilise un cache `$GLOBALS['tiana_petals_pdo']` si un PDO existe déjà (utile dans une même requête).
- Crée le PDO SQLite avec :
  - `ATTR_ERRMODE => ERRMODE_EXCEPTION` : toute erreur SQL lève une exception ;
  - `ATTR_DEFAULT_FETCH_MODE => FETCH_ASSOC` : les résultats sont des tableaux associatifs ;
  - `ATTR_EMULATE_PREPARES => false` : vraies requêtes préparées.
- Active `PRAGMA foreign_keys = ON` (SQLite ne les active pas par défaut).
- Exécute `database/Schema.sql`. Le schéma utilise `CREATE TABLE IF NOT EXISTS` et `INSERT OR IGNORE`, il est donc rejouable à chaque requête sans casser la base.
- Vérifie que les clés étrangères sont bien actives.
- Stocke le PDO dans `$GLOBALS` et le retourne.

> Conséquence : à chaque requête HTTP, `Schema.sql` est réexécuté. C’est idempotent mais coûteux ; en production on chargerait le schéma une seule fois (migration).

### 3.5 `config/routes.php`

Retourne une closure qui enregistre toutes les routes via `Flight::route(méthode URL, callable)`.

Routes publiques / client :

| Méthode | URL | Méthode de contrôleur | Rôle |
|---|---|---|---|
| GET | `/` | `CatalogueController::index` | Catalogue |
| GET | `/produits/@id` | `CatalogueController::show` | Détail produit |
| GET/POST | `/connexion` | `ClientController::loginForm` / `login` | Connexion |
| GET/POST | `/inscription` | `ClientController::registerForm` / `register` | Inscription |
| POST | `/deconnexion` | `ClientController::logout` | Déconnexion |
| GET/POST | `/compte` | `ClientController::account` / `updateAccount` | Compte (sans historique) |
| GET/POST | `/profil` | `ClientController::profile` / `updateProfile` | Profil + commandes |
| GET | `/panier` | `ClientController::cart` | Panier |
| POST | `/panier/ajouter` | `ClientController::addToCart` | Ajouter |
| POST | `/panier/modifier` | `ClientController::updateCart` | Modifier quantité |
| POST | `/panier/supprimer` | `ClientController::removeFromCart` | Supprimer |
| POST | `/commande/achat` | `ClientController::buyNow` | Achat direct |
| GET/POST | `/commande` | `ClientController::checkout` / `placeOrder` | Commande |

Routes admin :

| Méthode | URL | Contrôleur | Accès |
|---|---|---|---|
| GET | `/admin` | `AdminController::dashboard` | gestionnaire/admin |
| GET | `/admin/commandes` | `orders` | gestionnaire/admin |
| GET | `/admin/commandes/nouveau` | `orderCreateForm` | gestionnaire/admin |
| POST | `/admin/commandes/nouveau` | `createOrder` | gestionnaire/admin |
| GET | `/admin/commandes/@id` | `orderDetail` | gestionnaire/admin |
| POST | `/admin/commandes/modifier` | `updateOrder` | gestionnaire/admin |
| GET | `/admin/produits` | `products` | gestionnaire/admin |
| POST | `/admin/produits/ajouter` | `addProduct` | gestionnaire/admin |
| POST | `/admin/produits/modifier` | `updateProduct` | gestionnaire/admin |
| POST | `/admin/produits/supprimer` | `deleteProduct` | gestionnaire/admin |
| POST | `/admin/produits/supprimer-definitivement` | `hardDeleteProduct` | admin |
| GET | `/admin/clients` | `ClientManagementController::index` | gestionnaire/admin |
| GET | `/admin/clients/nouveau` | `createForm` | gestionnaire/admin |
| POST | `/admin/clients/nouveau` | `create` | gestionnaire/admin |
| GET | `/admin/clients/@id/modifier` | `editForm` | gestionnaire/admin |
| POST | `/admin/clients/modifier` | `update` | gestionnaire/admin |
| POST | `/admin/clients/supprimer` | `delete` | gestionnaire/admin |
| POST | `/admin/clients/supprimer-definitivement` | `hardDelete` | admin |
| GET | `/admin/clients/@id` | `detail` | gestionnaire/admin |
| GET | `/admin/acces` | `AdminAccessController::index` | admin |
| POST | `/admin/acces/ajouter` | `create` | admin |
| POST | `/admin/acces/role` | `updateRole` | admin |

**Ordre des routes** : `/admin/commandes/nouveau` est déclaré avant `/admin/commandes/@id` pour que « nouveau » ne soit pas capturé comme un identifiant. Même chose pour `/admin/clients/nouveau` avant `/admin/clients/@id`.

---

## 4. Base de données SQLite

### 4.1 `database/Schema.sql`

#### Table `utilisateurs`

```sql
id INTEGER PRIMARY KEY AUTOINCREMENT
nom TEXT NOT NULL
email TEXT NOT NULL COLLATE NOCASE UNIQUE
telephone TEXT NOT NULL DEFAULT ''
adresse_livraison TEXT NOT NULL DEFAULT ''
mot_de_passe TEXT NOT NULL
role TEXT NOT NULL DEFAULT 'client'
     CHECK (role IN ('client', 'utilisateur', 'gestionnaire', 'admin'))
date_creation TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
date_modification TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
deleted_at TEXT
```

- `COLLATE NOCASE` : `Admin@X.com` et `admin@x.com` sont considérés identiques pour l’unicité.
- `UNIQUE` empêche les doublons d’e-mail.
- `CHECK` limite les rôles aux 4 valeurs connues.
- `deleted_at` : suppression logique. `NULL` = actif.
- Index `idx_utilisateurs_role` pour accélérer les filtres par rôle.

#### Table `categories`

```sql
id, code UNIQUE, libelle UNIQUE, deleted_at
```

- `code` : `bouquet` ou `fleur`, utilisé par le code PHP.
- `libelle` : nom affichable.
- Données de référence insérées par le schéma :
  - `bouquet` / « Bouquet »
  - `fleur` / « Fleur à l’unité »

#### Table `produits`

```sql
id
categorie_id INTEGER NOT NULL REFERENCES categories(id) ON DELETE RESTRICT
nom TEXT NOT NULL
prix NUMERIC NOT NULL CHECK (prix > 0)
promo INTEGER NOT NULL DEFAULT 0 CHECK (promo BETWEEN 0 AND 90)
stock INTEGER NOT NULL DEFAULT 0 CHECK (stock >= 0)
image_path TEXT
description TEXT
actif INTEGER NOT NULL DEFAULT 1 CHECK (actif IN (0,1))
date_creation, date_modification, deleted_at
```

- `ON DELETE RESTRICT` : impossible de supprimer une catégorie encore utilisée.
- `prix > 0`, `promo` entre 0 et 90 %, `stock >= 0` : contraintes métier.
- `actif` + `deleted_at` : double mécanisme. L’archivage met `actif=0` et `deleted_at`.
- Index sur `categorie_id` et sur `(actif, deleted_at)` pour les requêtes du catalogue.

#### Table `livreurs`

```sql
id, nom UNIQUE, actif (0/1), date_creation, deleted_at
```

- Données de référence : `Marouane`, `Tsiry`, `Rivelio`.
- Ces noms sont aussi codés en dur dans `AdminController::COURIERS` ; la base est la source de vérité pour la clé étrangère de commande.

#### Table `commandes`

```sql
id
reference TEXT NOT NULL UNIQUE          -- ex. CMD-A1B2C3D4E5
utilisateur_id INTEGER NOT NULL REFERENCES utilisateurs(id) ON DELETE RESTRICT
livreur_id INTEGER REFERENCES livreurs(id) ON DELETE SET NULL
adresse_livraison TEXT NOT NULL
paiement_mode TEXT NOT NULL CHECK (paiement_mode IN ('mobile_money','cash'))
paiement_reference TEXT
montant_total NUMERIC NOT NULL DEFAULT 0 CHECK (montant_total >= 0)
statut TEXT NOT NULL DEFAULT 'en attente'
       CHECK (statut IN ('en attente','en cours','livré','annulé'))
date_creation, date_modification, deleted_at
```

- Une commande appartient à un utilisateur ; l’adresse est **copiée** au moment de la commande (snapshot).
- `livreur_id` peut être `NULL` (« non assigné »).
- Le total est recalculé par le code à partir des lignes, pas saisi par l’utilisateur.
- `ON DELETE RESTRICT` sur l’utilisateur : impossible de supprimer un compte qui a des commandes.
- Index sur `utilisateur_id` et `(statut, date_creation)`.

#### Table `commande_articles`

```sql
id
commande_id INTEGER NOT NULL REFERENCES commandes(id) ON DELETE CASCADE
produit_id INTEGER REFERENCES produits(id) ON DELETE SET NULL
nom_produit TEXT NOT NULL
prix_unitaire NUMERIC NOT NULL CHECK (prix_unitaire >= 0)
quantite INTEGER NOT NULL CHECK (quantite > 0)
```

- `ON DELETE CASCADE` : supprimer une commande supprime ses lignes.
- `produit_id` peut devenir `NULL` si le produit est supprimé définitivement : l’historique garde `nom_produit` et `prix_unitaire`.
- C’est un **snapshot** : si le produit change de nom/prix plus tard, la commande ne change pas.
- Index sur `commande_id` et `produit_id`.

#### Données de référence

Le schéma insère aussi, avec `INSERT OR IGNORE`, les catégories et les trois livreurs. Ces insertions sont donc rejouables.

### 4.2 `database/seed.sql`

- Insère deux comptes de démonstration :
  - `admin@fleur.test` / mot de passe `FleurDemo2026!` (hash bcrypt présent dans le fichier), rôle `admin` ;
  - `client@fleur.test` / même mot de passe, rôle `client`.
- Insère deux produits :
  - « Bouquet de roses » (catégorie `bouquet`, 49,90, promo 20 %, stock 18) ;
  - « Tournesols à l’unité » (catégorie `fleur`, 5,50, stock 40).
- Les utilisateurs utilisent `INSERT OR IGNORE` (idempotent grâce à l’e-mail unique).
- Les produits sont protégés par `AND NOT EXISTS (...)` pour ne pas créer de doublons si le seed est rejoué.

> Le README indique bien `FleurDemo2026!`. Le fichier `Connexion_Demo` à la racine donne d’autres identifiants (`@tianapetals.test`) qui correspondent à l’ancienne version JSON, pas à la base actuelle.

### 4.3 Anciens fichiers `data/*.json`

- `data/produits.json`, `data/comptes.json`, `data/commandes.json` sont les données de l’ancienne version « sans base ».
- **Ils ne sont plus lus par l’application actuelle.** Ils servent d’archive/historique.
- `data/commandes.json` contient `[]`.
- Les hash de `comptes.json` ne correspondent pas aux mots de passe du fichier `Connexion_Demo` (le client legacy ne correspond à aucun des mots de passe testés), ce qui confirme que ces fichiers sont obsolètes.

---

## 5. `BaseController` : le socle commun

`app/controllers/BaseController.php` est une classe abstraite dont héritent les 5 contrôleurs. Elle centralise :

- le rendu avec layout ;
- le CSRF ;
- le contrôle d’accès ;
- les flashs et anciennes saisies ;
- la lecture des entrées POST/GET ;
- le comptage du panier ;
- la validation des chemins d’image ;
- la détection des requêtes AJAX/JSON ;
- l’envoi de réponses JSON.

### 5.1 Constructeur

```php
public function __construct(
    protected readonly array $config,
    protected readonly PDO $pdo
) {}
```

- `$config` : tableau de configuration (nom + chemins).
- `$pdo` : connexion SQLite partagée.
- `readonly` : ces propriétés ne peuvent plus être réassignées après construction.
- Les classes enfants appellent `parent::__construct($config, $pdo)`.

### 5.2 `renderPage(string $view, string $title, array $data = [])`

C’est la méthode de rendu standard.

1. `$csrfToken = $this->csrfToken()`.
2. `$flash = $this->consumeFlash()` : récupère le message flash puis l’efface de la session.
3. Fusionne `$data` avec :
   - `csrfToken` ;
   - `fieldErrors` extraits du flash.
   
   L’opérateur `+` donne priorité aux clés de `$data` : si une vue passe explicitement `csrfToken`, elle gagne, mais ce n’est pas utilisé.
4. Récupère `oldInput` depuis `$data` s’il s’agit d’un tableau.
5. Rend le layout avec :
   - `title`, `appName` ;
   - `content` = rendu de la vue enfant via `Flight::view()->fetch($view, $contentData)` ;
   - `client` = `$_SESSION['client']` ou `null` ;
   - `cartCount` ;
   - `csrfToken` ;
   - `flash` ;
   - `fieldErrorForm` et `fieldErrorId` pour que le JS sache quel formulaire produit a échoué.
6. `Flight::render('layout', ...)` rend `layout.php` et envoie la réponse.

> Le layout est le seul à être rendu par Flight ; les vues enfants sont rendues en chaîne (`fetch`) puis injectées dans `$content`.

### 5.3 `csrfToken(): string`

- Si `$_SESSION['csrf_token']` n’existe pas ou n’est pas une chaîne, génère 32 octets aléatoires (`random_bytes(32)`) et les encode en hexadécimal (64 caractères).
- Retourne le jeton.
- Un seul jeton par session, réutilisé par tous les formulaires.

### 5.4 `hasValidCsrfToken(): bool`

- Lit `$_POST['csrf_token']`.
- Vérifie que c’est une chaîne.
- Compare avec `hash_equals($this->csrfToken(), $submittedToken)` pour éviter les attaques temporelles.

### 5.5 `requireCsrf(string $returnTo): bool`

- Si le jeton est valide : retourne `true`.
- Sinon :
  - si la requête attend du JSON : envoie une réponse 419 avec `{ok:false, type:'error', message:...}` ;
  - sinon : flash d’erreur + redirection 303 vers `$returnTo` ;
  - retourne `false`.

Tous les POST sensibles appellent cette méthode en premier.

### 5.6 Contrôle d’accès

- `requireClient($returnTo)` :
  - recharge l’identité depuis la base (`authenticatedIdentity`) ;
  - accepte les rôles `client` et `utilisateur` ;
  - si connecté mais rôle interne : 403 JSON ou redirection vers l’accueil de son rôle (`staffHome`) ;
  - si non connecté : mémorise `$_SESSION['return_after_login']`, flash, redirection `/connexion`.
- `requireAdmin($returnTo)` : `requireRoles(['admin'], ...)`.
- `requireManager($returnTo)` : `requireRoles(['gestionnaire','admin'], ...)`.
- `requireOrderStaff($returnTo)` : identique à manager (les deux gèrent les commandes).
- `requireRoles(array $roles, string $returnTo)` :
  - appelle `authenticatedIdentity()` ;
  - vérifie `id`, `email`, `role` ;
  - si le rôle est dans la liste : `true` ;
  - sinon 403 JSON ou flash + redirection ;
  - si non connecté : mémorisation de la destination + redirection connexion.
- `staffHome($role)` :
  - `client`/`utilisateur` → `/profil` ;
  - `gestionnaire`/`admin` → `/admin` ;
  - autre → `/`.

### 5.7 `authenticatedIdentity(): ?array`

Méthode privée cruciale :

1. Lit `$_SESSION['client']`. Si absent ou incomplet : `null`.
2. Valide l’ID avec `filter_var(..., FILTER_VALIDATE_INT)`, exige > 0 et un e-mail string.
3. Requête SQL :
   ```sql
   SELECT id, nom, email, telephone, adresse_livraison, `role`
   FROM utilisateurs
   WHERE id = :id AND deleted_at IS NULL
   ```
4. Si l’utilisateur n’existe plus, est supprimé logiquement, ou si l’e-mail en session ne correspond plus à celui de la base (`hash_equals`), la session est vidée et la méthode retourne `null`.
5. Sinon, met à jour `$_SESSION['client']` avec les données fraîches (nom, e-mail, téléphone, adresse, rôle) et retourne ce tableau.

> Conséquence : un changement de rôle ou une suppression de compte prend effet **dès la requête suivante**, sans attendre une reconnexion. Le rôle n’est jamais uniquement lu depuis la session.

### 5.8 Flashs et anciennes saisies

- `setFlash($type, $message, $oldInput = [], $fieldErrors = [])` :
  - stocke dans `$_SESSION['flash']` : `type`, `message`, `fieldErrors` ;
  - si `$oldInput` non vide, stocke aussi `$_SESSION['old_input']`.
- `consumeFlash()` : lit puis supprime `$_SESSION['flash']`.
- `consumeOldInput()` : lit puis supprime `$_SESSION['old_input']`.

> Les flashs survivent à une redirection (pattern POST → Redirect → GET), ce qui évite le renvoi de formulaire et permet de réafficher les erreurs.

### 5.9 Lecture des entrées

- `postString($key)` : `$_POST[$key]` si string, puis `trim()`.
- `postRawString($key)` : idem sans `trim()` (pour les mots de passe : les espaces comptent).
- `postPositiveInteger($key)` : accepte string ou int, `FILTER_VALIDATE_INT`, retourne l’entier seulement s’il est > 0, sinon `null`.
- `queryString($key)` : `$_GET[$key]` si string, puis `trim()`.

### 5.10 `cartCount(): int`

- Lit `$_SESSION['panier']`.
- Additionne uniquement les quantités qui sont des entiers > 0.
- Ignore les valeurs corrompues.
- Sert à afficher le badge du panier dans le layout.

### 5.11 `productImagePath(mixed $path): ?string`

Sécurise l’affichage d’une image :

- doit être une chaîne commençant par `uploads/produits/` ;
- `basename($path)` doit être identique au chemin complet après ce préfixe (empêche `../`, sous-dossiers, etc.) ;
- le fichier doit exister dans `public/uploads/produits/` ;
- sinon retourne `null`.

### 5.12 `wantsJsonResponse(): bool`

Retourne `true` si :

- l’en-tête `Accept` contient `application/json` ;
- ou `X-Requested-With: XMLHttpRequest`.

C’est ce qui permet aux mêmes actions de répondre soit en JSON (AJAX), soit en HTML/redirection (formulaire classique).

### 5.13 `sendJsonResponse(int $status, array $payload): never`

- Applique le statut HTTP ;
- `Content-Type: application/json; charset=utf-8` ;
- `Cache-Control: no-store` ;
- encode en JSON avec `JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE` ;
- envoie et `exit`.
- Le type `never` indique que la fonction ne retourne jamais.

---

## 6. Les modèles

### 6.1 `UserModel`

Responsable de la table `utilisateurs` (hors mise à jour de profil directe faite dans `ClientController`).

- `__construct(PDO $pdo)`.
- `findByEmail(string $email): ?array` :
  - sélectionne id, nom, email, téléphone, adresse, mot de passe, rôle ;
  - `deleted_at IS NULL` ;
  - hydrate le résultat.
- `findById(int $id): ?array` : même chose par ID.
- `create($name, $email, $phone, $address, $passwordHash): array` :
  - `INSERT` avec rôle forcé à `client` ;
  - remplace `null` par `''` pour téléphone/adresse ;
  - relit l’utilisateur créé via `lastInsertId()` et `findById()` ;
  - lève une exception si introuvable.
- `updateProfile(...)` et `updatePassword(...)` : mises à jour ciblées (présentes mais non utilisées par le contrôleur actuel, qui fait son propre UPDATE).
- `getClients(?string $roleFilter = 'client'): array` :
  - `'client'` → rôles `client` **et** `utilisateur` ;
  - `null` → tous les rôles ;
  - autre valeur → rôle exact ;
  - tri par nom puis id.
- `findClient(string|int $id): ?array` :
  - valide l’ID ;
  - uniquement `client`/`utilisateur`, non supprimé ;
  - retourne les champs publics (sans mot de passe).
- `countClients(...)` : même filtre que `getClients`, retourne un count.
- `hasOrders(int $userId): bool` : compte les commandes non supprimées de l’utilisateur.
- `hydrateUser(array $data): array` :
  - caste tous les champs ;
  - ajoute `client_id` : l’ID si le rôle est `client`/`utilisateur`, sinon `null`.
  - Ce `client_id` sert à `ClientController::login()` pour vérifier la cohérence.

### 6.2 `ProductModel`

Responsable de la table `produits` + jointure `categories`.

- `loadActive()` : `search('')`.
- `findById(int $id)` :
  - jointure catégorie ;
  - conditions `p.actif = 1`, `p.deleted_at IS NULL`, `c.deleted_at IS NULL`.
- `search($search, $type, $sort, $direction)` :
  - colonnes de tri autorisées : `nom`, `prix`, `promo`, `stock` (whitelist → pas d’injection SQL) ;
  - direction `desc` ou `asc` ;
  - conditions fixes d’activité ;
  - recherche `LIKE` sur nom ou description ;
  - filtre sur `c.code` ;
  - `ORDER BY ... , p.id DESC` ;
  - formate chaque ligne.
- `format(array $product)` :
  - caste id, prix, promo, stock ;
  - calcule `prix_final = round(prix * (1 - promo/100), 2)` ;
  - transforme `description null` en `''`.
- `create(...)` :
  - résout `categorie_id` via `categoryId($type)` ;
  - insère nom, prix, promo, stock, image, description (null si vide).
- `update(...)` : même logique, avec `date_modification`.
- `delete(int $id)` : archivage logique (`actif=0`, `deleted_at=CURRENT_TIMESTAMP`).
- `categoryId(string $code): int` :
  - cherche l’ID de la catégorie active ;
  - lève `InvalidArgumentException` si inconnue.
- `format` est la seule méthode qui expose `prix_final`.

> `ProductModel::update()` existe mais `AdminController::updateProduct()` utilise un UPDATE SQL direct pour pouvoir gérer l’image avec `COALESCE`.

### 6.3 `OrderModel`

C’est le modèle le plus complexe. Il gère la création, la lecture et la mise à jour des commandes.

#### `create(int $clientId, string $paymentMethod, ?string $paymentReference, array $articles): string`

1. Refuse un tableau d’articles vide.
2. Génère une référence `CMD-` + 10 caractères hexadécimaux majuscules (`bin2hex(random_bytes(5))`).
3. Ouvre une transaction.
4. Vérifie que l’utilisateur existe et possède une adresse non vide.
5. Prépare :
   - la lecture produit (`nom, prix, promo, stock`) ;
   - la décrémentation de stock conditionnelle :
     ```sql
     UPDATE produits
     SET stock = stock - :deduct
     WHERE id = :id AND actif = 1 AND deleted_at IS NULL
           AND stock >= :minimum_quantity
     ```
6. Pour chaque article :
   - valide `produit_id` et `quantite` (entiers > 0) ;
   - lit le produit ; s’il n’existe plus → `DomainException` ;
   - vérifie le stock ; si insuffisant → `DomainException` ;
   - exécute la décrémentation ; si `rowCount() !== 1`, le stock a changé entre-temps → `DomainException` ;
   - calcule le prix unitaire remisé et le total ;
   - mémorise la ligne (id, nom, prix unitaire, quantité).
7. Arrondit le total à 2 décimales.
8. Insère la commande avec statut `'en attente'`.
9. Insère chaque ligne dans `commande_articles` (snapshot du nom et du prix).
10. `commit()`.
11. En cas d’exception : `rollBack()` si une transaction est active, puis relance l’exception.
12. Retourne la référence.

> La transaction + la condition `stock >= quantité` garantissent qu’on ne vend pas plus que le stock, même en cas de commandes simultanées.

#### `findByReference(string $reference): ?array`

- Charge **toutes** les commandes via `loadOrders`, puis cherche celle dont `id` (la référence) correspond.
- Fonctionnel mais inefficace : une requête dédiée serait préférable.

#### `listForUser(int $userId): array`

- `loadOrders(..., $userId)` : uniquement les commandes de l’utilisateur.

#### `listAll(...)`

- Délègue à `loadOrders` avec filtres statut/recherche/tri.
- `$roleFilter` est accepté mais utilisé seulement dans `loadOrders`.

#### `loadOrders(...)` (privée)

Construit une requête avec jointures :

```sql
FROM commandes co
INNER JOIN utilisateurs u ON u.id = co.utilisateur_id
LEFT JOIN livreurs l ON l.id = co.livreur_id AND l.deleted_at IS NULL
LEFT JOIN commande_articles ca ON ca.commande_id = co.id
```

Filtres dynamiques :

- `co.deleted_at IS NULL` toujours ;
- `co.statut = :statut` si fourni ;
- recherche sur référence, nom client, e-mail client, ou nom de produit via `EXISTS` sur `commande_articles` ;
- `co.utilisateur_id = :user_id` si fourni ;
- `roleFilter === 'client'` → `u.role = 'client'` (attention : n’inclut pas `utilisateur`).

Tri whitelisté : `date`, `client`, `montant`, `statut`.

Puis agrège les lignes SQL en tableau de commandes :

- une entrée par référence ;
- `articles` rempli ligne par ligne ;
- `sous_total = prix_unitaire * quantité` ;
- `database_id` (id interne) et `id` (référence) sont distingués.

#### `updateStatus(string $orderId, string $status, ?string $courier): bool`

1. Si un livreur est fourni :
   - cherche son ID par nom, actif et non supprimé ;
   - si introuvable → `false`.
2. Ouvre une transaction.
3. Lit la commande par référence.
4. Si introuvable → rollback + `false`.
5. Si la commande est déjà `annulé` et qu’on veut un autre statut → rollback + `false`.
6. Si on passe à `annulé` (et qu’elle ne l’était pas) :
   - lit les articles avec `produit_id` non nul ;
   - pour chaque article, réincrémente le stock.
7. Met à jour `statut`, `livreur_id`, `date_modification`.
8. Commit.
9. Retourne `rowCount() > 0`.

> L’annulation est la seule transition qui remet le stock. Une commande annulée ne peut plus être « ressuscitée ».

### 6.4 `CartModel`

Le panier vit uniquement en session (`$_SESSION['panier']`), pas en base.

- Constante `MAX_QUANTITY = 99`.
- `add($productId, $quantity)` : ajoute à la quantité existante.
- `update($productId, $quantity)` : remplace la quantité si le produit est déjà dans le panier.
- `remove($productId)` : supprime la ligne.
- `clear()` : vide le panier.
- `getItems()` : retourne le panier nettoyé.
- `getQuantity($productId)` : quantité d’un produit ou 0.
- `sessionCart()` (privée) :
  - lit `$_SESSION['panier']` ;
  - ignore tout ce qui n’est pas un tableau ;
  - valide chaque clé comme entier > 0 ;
  - valide chaque quantité comme entier entre 1 et 99 ;
  - reconstruit un tableau propre.

> Le panier n’est pas lié à un utilisateur en base : il survit à la connexion tant que la session dure. Deux navigateurs = deux paniers.

---

## 7. Les contrôleurs

### 7.1 `CatalogueController`

- Constructeur : crée `ProductModel`.
- `index()` :
  - lit `q` (recherche), `type`, `tri`, `sens` ;
  - `type` accepté seulement si `bouquet` ou `fleur` ;
  - `tri` accepté seulement si `nom` ou `prix` ;
  - `sens` = `desc` ou `asc` ;
  - appelle `ProductModel::search` ;
  - rend `catalogue` avec produits + filtres.
- `show(string $id)` :
  - valide l’ID ;
  - si invalide ou introuvable → `null` ;
  - si `null`, `Flight::response()->status(404)` ;
  - rend `produit_detail` avec le produit (ou `null`) et les anciennes saisies.

### 7.2 `ClientController`

Le plus gros contrôleur côté client. Constructeur : `UserModel`, `CartModel`, `ProductModel`.

#### `currentClient()`

- Lit `$_SESSION['client']`.
- Retourne le tableau seulement s’il contient `id`, `email`, `role`.
- Ne recharge pas la base (contrairement à `BaseController::authenticatedIdentity`).

#### `registerForm()`

- Si déjà connecté → redirection vers l’accueil de son rôle.
- Sinon rend `inscription` avec `oldInput`.

#### `register()`

1. `requireCsrf('/inscription')`.
2. Lit nom, e-mail (lowercase), téléphone, adresse, mot de passe brut, confirmation.
3. Prépare `oldInput` sans les mots de passe.
4. Valide :
   - nom 1–120 ;
   - e-mail valide ≤ 180 ;
   - téléphone ≤ 40 ;
   - adresse obligatoire ≤ 65535 ;
   - mot de passe 8–72 octets ;
   - confirmation identique.
5. En cas d’erreurs → flash + redirection `/inscription`.
6. `UserModel::create(..., password_hash($password, PASSWORD_DEFAULT))`.
7. Gestion du doublon d’e-mail :
   - code `23000` + `errorInfo[1] == 1062` (MySQL) ou message `unique constraint failed` (SQLite) ;
   - flash + redirection.
   - Remarque : `setFlash` est appelé avec un 5e argument identique au 4e, redondant (PHP ignore l’argument en trop pour une fonction utilisateur).
8. Succès : flash + redirection `/connexion`.

#### `loginForm()`

- Si déjà connecté → redirection selon rôle.
- Sinon rend `connexion`.

#### `login()`

1. CSRF.
2. E-mail lowercase + mot de passe brut.
3. `findByEmail`.
4. Vérifie :
   - compte trouvé ;
   - rôle parmi `client`, `utilisateur`, `gestionnaire`, `admin` ;
   - si rôle client/utilisateur, `client_id !== null` ;
   - `password_verify`.
5. Si OK :
   - `session_regenerate_id(true)` (anti-fixation de session) ;
   - supprime l’ancien jeton CSRF ;
   - écrit `$_SESSION['client']` ;
   - destination = `return_after_login` ou accueil du rôle ;
   - `safeLocalPath()` pour empêcher une redirection externe ;
   - flash + redirection 303.
6. Sinon flash d’erreur + redirection `/connexion`.

#### `logout()`

- CSRF.
- Vide `$_SESSION`.
- `session_regenerate_id(true)`.
- Flash + redirection `/`.

#### `account()` / `profile()`

- `requireClient`.
- `renderProfile(false)` / `renderProfile(true)`.

#### `updateAccount()` / `updateProfile()`

- Délèguent à `saveProfile('/compte')` ou `saveProfile('/profil')`.

#### `cart()`

- Récupère les articles du panier (`CartModel::getItems`).
- Pour chaque produit :
  - `ProductModel::findById` ;
  - prix unitaire = `prix_final` ou 0 si indisponible ;
  - sous-total.
- Rend `panier` avec :
  - articles ;
  - total ;
  - `checkoutEnabled` (panier non vide et aucun produit indisponible) ;
  - `oldInput`.

#### `addToCart()`

- CSRF.
- Supprime un éventuel achat direct (`achat_direct`).
- Valide produit + quantité 1–99.
- En cas d’erreur : flash + redirection vers le produit ou `/`.
- Sinon `CartModel::add`, flash succès, redirection `/panier`.

#### `updateCart()`

- CSRF.
- Valide produit, quantité 1–99, présence dans le panier, produit toujours actif.
- Met à jour ou flash erreur + `/panier`.

#### `removeFromCart()`

- CSRF.
- Exige `confirmer=oui`, un produit valide et présent.
- `CartModel::remove`, flash, `/panier`.

#### `buyNow()`

- CSRF.
- Valide produit + quantité.
- Stocke `$_SESSION['achat_direct'] = ['produit_id'=>..., 'quantite'=>...]`.
- `requireClient('/commande')` : si non connecté, la redirection vers connexion mémorise `/commande`.
- Redirige vers `/commande`.

#### `checkout()`

- `requireClient('/commande')`.
- `checkoutItems()`.
- Si vide ou produit indisponible → flash info + `/panier`.
- Sinon rend `commande` avec articles, total, client, anciennes saisies.

#### `placeOrder()`

1. CSRF + `requireClient`.
2. `checkoutItems()` ; si vide/indisponible → `/panier`.
3. Valide `mode_paiement` (`mobile_money` ou `cash`) et `reference_paiement` ≤ 100.
4. Vérifie que le client a une adresse.
5. `new OrderModel($pdo)->create(...)` dans un `try`.
6. `DomainException` (stock, produit disparu) → flash + `/panier`.
7. Si achat direct : supprime `achat_direct` (le panier n’est pas touché) ; sinon vide le panier.
8. Flash succès avec la référence + redirection `/profil`.

#### `saveProfile(string $returnTo)` (privée)

1. CSRF + `requireClient`.
2. Lit nom, e-mail lowercase, contact, adresse, ancien mot de passe, nouveau, confirmation.
3. Valide nom/e-mail/contact/adresse.
4. Récupère le hash actuel en base.
5. Détecte un changement de mot de passe si **au moins un** des trois champs est non vide.
6. Si changement :
   - ancien mot de passe obligatoire et `password_verify` ;
   - nouveau 8–72 octets ;
   - confirmation identique.
7. Exécute un UPDATE global (profil + mot de passe, même si inchangé).
8. Gère le doublon d’e-mail.
9. Met à jour `$_SESSION['client']` (nom, email, contact, adresse).
10. Flash + redirection.

> L’e-mail en session est mis à jour ; sans cela, `authenticatedIdentity()` invaliderait la session à la requête suivante.

#### `checkoutItems()` (privée)

- Si `achat_direct` existe et est valide (ints) :
  - recharge le produit ;
  - retourne une seule ligne, même si le produit est `null` (pour que le contrôleur puisse détecter l’indisponibilité).
- Sinon parcourt le panier et construit les lignes.
- Chaque ligne contient `produit_id`, `produit`, `nom`, `quantite`, `prix_unitaire`, `sous_total`.

#### `renderProfile(bool $showOrders)`

- Vérifie le client.
- Si `$showOrders` : `OrderModel::listForUser`.
- Rend `profil` avec client, commandes, booléen et anciennes saisies.

#### Autres helpers

- `itemsTotal(array $items)` : somme des `sous_total`, arrondie.
- `hasUnavailableProducts(array $items)` : vrai si un `produit` est `null`.
- `safeLocalPath(mixed $path)` : n’accepte qu’un chemin local commençant par un seul `/` ; sinon `/profil`. Empêche `//evil.com`.
- `homeForRole(string $role)` : `/profil` pour client/utilisateur, `/admin` pour gestionnaire/admin, `/` sinon.

### 7.3 `AdminController`

Gère le tableau de bord, les commandes et les produits.

Constantes :

- `ORDER_PAGE_SIZE = 15`
- `PRODUCT_PAGE_SIZE = 12`
- `STATUSES` : libellés + descriptions des 4 statuts ;
- `COURIERS` : `Marouane`, `Tsiry`, `Rivelio`.

Constructeur : `UserModel`, `ProductModel`, `OrderModel`.

#### `dashboard()`

- `requireManager('/admin')`.
- `OrderModel::listAll()` (toutes les commandes).
- Compte les commandes par statut.
- Calcule le montant total **hors commandes annulées**.
- Compte les produits actifs (`actif=1 AND deleted_at IS NULL`).
- `canManageAccess` = rôle admin.
- Rend `admin_dashboard`.

#### `orders()`

- `requireOrderStaff('/admin/commandes')`.
- Filtres :
  - `statut` whitelisté ;
  - `q` recherche ;
  - `tri` parmi `date`, `client`, `montant`, `statut` ;
  - `sens` asc/desc.
- `OrderModel::listAll(...)`.
- Pagination **en PHP** : `count`, `ceil`, `array_slice` (15 par page).
- Rend `admin_commandes` avec pagination et `canManageOrders`.

#### `products()`

- `requireManager('/admin/produits')`.
- Filtres `q`, `type`, `tri`, `sens`.
- Construit la clause WHERE + paramètres.
- `COUNT(*)` pour le nombre total.
- Pagination SQL avec `LIMIT :limit OFFSET :offset` (12 par page).
- Formate les produits (id, nom, type, prix, promo, stock, prix_final, image sécurisée, description).
- Si admin : liste des produits archivés (`deleted_at IS NOT NULL`).
- Rend `admin_produits`.

#### `orderDetail(string $id)`

- `requireOrderStaff`.
- `OrderModel::findByReference`.
- Si introuvable : statut 404.
- Rend `admin_commande` avec statuts, livreurs, `canManageOrders`.

#### `orderCreateForm()`

- `requireOrderStaff`.
- Clients via `UserModel::getClients('client')` (inclut `utilisateur`).
- Produits via `ProductModel::loadActive()`.
- Rend `admin_commande_form`.

#### `createOrder()`

1. `requireOrderStaff` + CSRF.
2. Lit `client_id`, `produit_id`, `quantite`, `mode_paiement`, `reference_paiement`.
3. Valide IDs, quantité ≤ 99, mode de paiement, référence ≤ 100.
4. En cas d’erreur : `finishAction` avec erreurs par champ.
5. Vérifie que le client existe, a un rôle client/utilisateur et `client_id` non nul.
6. Vérifie que le produit existe et que le stock suffit.
7. `OrderModel::create` avec une seule ligne.
8. `DomainException` → `finishAction` erreur.
9. Succès → `finishAction` succès vers `/admin/commandes`.

#### `addProduct()`

1. `requireManager` + CSRF.
2. `validateProductInput('add')`.
3. `storeProductImage()` (peut lever `InvalidArgumentException`).
4. `ProductModel::create`.
5. Si PDOException : supprime l’image déjà enregistrée puis relance.
6. `finishAction` succès.

#### `updateProduct()`

1. `requireManager` + CSRF.
2. Valide l’ID.
3. `validateProductInput('edit', $productId)`.
4. Lit l’image existante.
5. Prépare un UPDATE direct avec :
   ```sql
   image_path = COALESCE(:image_path, image_path)
   ```
   → si aucune nouvelle image, l’ancienne est conservée.
6. `storeProductImage()`.
7. Exécute l’UPDATE.
8. En cas de PDOException : supprime la nouvelle image puis relance.
9. Si nouvelle image et ancienne existante : supprime l’ancienne.
10. `finishAction` succès.

#### `deleteProduct()`

1. `requireManager` + CSRF.
2. ID + confirmation `oui`.
3. Vérifie l’existence.
4. `ProductModel::delete` → archivage logique.
5. `finishAction` succès. L’image n’est pas supprimée ici (le produit archivé peut encore être consulté/réactivé plus tard ; la suppression définitive la retire).

#### `hardDeleteProduct()`

1. `requireAdmin` + CSRF.
2. ID + confirmation.
3. Vérifie que le produit est **déjà archivé** (`deleted_at IS NOT NULL`).
4. `DELETE FROM produits ...`.
5. Supprime l’image.
6. `finishAction`.

> Grâce à `commande_articles.produit_id ON DELETE SET NULL`, les lignes historiques restent intactes.

#### `updateOrder()`

1. `requireManager` + CSRF.
2. Lit `commande_id`, `statut`, `livreur`.
3. Valide :
   - référence non vide ≤ 80 ;
   - statut existant ;
   - livreur vide ou dans `COURIERS`.
4. `OrderModel::updateStatus`.
5. Si échec : `finishAction` erreur.
6. Sinon succès vers la fiche commande.

#### `validateProductInput(string $form, ?int $productId = null): ?array`

- Lit nom, type, prix (remplace `,` par `.`), promo, stock, description.
- Construit `oldInput` complet pour réaffichage.
- Valide :
  - nom 1–150 ;
  - type `bouquet`/`fleur` ;
  - prix > 0 et ≤ 99 999 999,99 ;
  - promo 0–90 ;
  - stock 0–4 294 967 295 ;
  - description ≤ 5 000.
- En cas d’erreur : `finishAction` + `null`.
- Sinon retourne les valeurs normalisées (prix arrondi à 2 décimales).

#### `productOldInput(string $form): array`

- Reconstruit les champs du formulaire produit pour les réafficher après erreur.

#### `storeProductImage(): ?string`

Sécurise l’upload :

1. Si `$_FILES['image']` absent → `null`.
2. Si `UPLOAD_ERR_NO_FILE` → `null` (pas d’image, ce n’est pas une erreur).
3. Si autre erreur d’upload → `InvalidArgumentException`.
4. Vérifie taille > 0 et ≤ `2 * 1024 * 1204` (typo : 1204 au lieu de 1024, soit environ 2,4 Mo) et `is_uploaded_file`.
5. Appelle `getimagesize()` en transformant les warnings en `ErrorException`, puis restaure le handler.
6. Whitelist MIME :
   - `image/jpeg` → `jpg`
   - `image/png` → `png`
   - `image/webp` → `webp`
7. Crée le dossier `public/uploads/produits` si nécessaire.
8. Génère un nom aléatoire : 16 octets en hexadécimal + extension.
9. `move_uploaded_file`.
10. Retourne `uploads/produits/<fichier>`.

#### `deleteProductImage(string $imagePath)`

- Vérifie que le chemin est exactement `uploads/produits/<basename>` (anti-traversée).
- Supprime le fichier s’il existe ; lève une exception si la suppression échoue.

#### `finishAction(...)`

- Si requête JSON :
  - statut 200 si succès, 422 sinon ;
  - payload `ok`, `type`, `message`, `refresh`, `refreshUrl`, `errors`.
- Sinon :
  - `setFlash` + redirection 303.
- C’est le point de sortie commun des actions admin asynchrones.

#### `queryString()`

- Redéfinie localement, identique à celle du parent (héritage possible mais redondance).

### 7.4 `ClientManagementController`

Gère les comptes clients côté admin.

- `PAGE_SIZE = 12`.
- Constructeur : `UserModel`.

#### `index()`

- `requireManager('/admin/clients')`.
- Recherche `q` sur nom, e-mail, téléphone.
- Tri whitelisté : `nom`, `email`, `date`, `commandes`.
- `COUNT(*)` avec filtre rôle client/utilisateur + recherche.
- Pagination 12.
- Liste avec `LEFT JOIN commandes` et `COUNT(DISTINCT co.id) AS nombre_commandes`, groupée par utilisateur.
- Si admin : liste des comptes archivés.
- Rend `admin_clients`.

#### `createForm()`

- `requireManager`.
- Rend `admin_client_form` en mode création.

#### `detail(string $id)`

- `requireManager`.
- `findClient($id)` ; 404 si absent.
- Récupère les commandes brutes du client.
- Rend `admin_client_detail`.

#### `editForm(string $id)`

- `requireManager`.
- `findClient` ; 404 si absent.
- Rend le formulaire en mode édition.

#### `create()`

1. `requireManager` + CSRF.
2. `validatedInput(true)` (mot de passe obligatoire).
3. Transaction :
   - `INSERT` utilisateur avec rôle `client` ;
   - mot de passe hashé.
4. Doublon d’e-mail → rollback + `finishAction` erreur.
5. Succès → `finishAction` vers `/admin/clients`.

#### `update()`

1. Lit `client_id` ; construit `returnTo`.
2. `requireManager` + CSRF.
3. `validatedInput(false)` (mot de passe optionnel).
4. Vérifie que le client existe.
5. Transaction :
   - UPDATE nom/email/téléphone/adresse ;
   - ajoute `mot_de_passe` seulement si fourni ;
   - `date_modification` ;
   - condition rôle client/utilisateur + non supprimé.
6. Doublon d’e-mail → rollback + erreur.
7. Succès → fiche client.

#### `delete()`

1. `requireManager` + CSRF.
2. ID + confirmation `oui`.
3. Vérifie l’existence.
4. `UPDATE utilisateurs SET deleted_at = CURRENT_TIMESTAMP ...` (archivage).
5. Succès.

#### `hardDelete()`

1. `requireAdmin` + CSRF.
2. ID + confirmation.
3. Compte **toutes** les commandes du client (même archivées) :
   - si > 0 → refus, car l’historique doit être préservé.
4. `DELETE` uniquement si le compte est déjà archivé (`deleted_at IS NOT NULL`).
5. Si `rowCount() === 0` → message « archivez d’abord ».
6. Succès.

#### `validatedInput(bool $requirePassword): ?array`

- Lit nom, e-mail lowercase, téléphone, adresse, mot de passe brut.
- Règles :
  - nom 1–120 ;
  - e-mail valide ≤ 180 ;
  - téléphone ≤ 40 ;
  - adresse obligatoire ≤ 65535 ;
  - mot de passe :
    - obligatoire en création : 8–72 ;
    - optionnel en édition : s’il est fourni, 8–72.
- En cas d’erreur : `finishAction` avec `oldInput` et erreurs.
- Retourne les valeurs.

#### Helpers

- `formReturnUrl()` : `/admin/clients/{id}/modifier` ou `/admin/clients`.
- `oldInput(array $values, ?int $clientId)` : retire le mot de passe, ajoute `form` (`create`/`edit`) et `client_id`.
- `isDuplicateEmail(PDOException)` : détection SQLite/MySQL.
- `finishAction(...)` : JSON ou flash + redirection.
- `bindSearch(PDOStatement, string $search)` : lie `%recherche%` à `:nom`, `:email`, `:telephone`.
- `queryString()` : redéfinition locale.

### 7.5 `AdminAccessController`

Réservé aux administrateurs.

- `STAFF_ROLES = ['gestionnaire', 'admin']`.
- Constructeur : `UserModel`.

#### `index()`

- `requireAdmin('/admin/acces')`.
- Sélectionne tous les comptes internes non supprimés, triés admin d’abord puis par nom.
- Rend `admin_access`.

#### `create()`

1. `requireAdmin` + CSRF.
2. Lit nom, e-mail lowercase, rôle, mot de passe.
3. Valide :
   - nom 1–120 ;
   - e-mail valide ≤ 180 ;
   - rôle gestionnaire/admin ;
   - mot de passe 8–72.
4. En cas d’erreur : `finishAction` avec anciennes valeurs (sans mot de passe).
5. `INSERT` avec téléphone et adresse vides.
6. Doublon d’e-mail → erreur.
7. Succès.

#### `updateRole()`

1. `requireAdmin` + CSRF.
2. Lit `utilisateur_id` + `role`.
3. Valide ID et rôle interne.
4. Lit le rôle actuel ; refuse si le compte n’existe pas ou n’est pas interne.
5. **Protection 1** : un admin ne peut pas retirer son propre rôle admin.
6. **Protection 2** : si on retire le rôle admin à un admin, vérifie qu’il reste au moins un autre admin actif.
7. `UPDATE role`.
8. Succès.

#### Helpers

- `isDuplicateEmail` (identique aux autres contrôleurs).
- `finishAction` : JSON ou flash + redirection.
- `queryString` : redéfinition locale.

---

## 8. Les vues

Toutes les vues sont des fichiers PHP inclus par Flight. Elles reçoivent les variables passées par `renderPage` ou directement par `Flight::view()->fetch`. Elles échappent les données avec `htmlspecialchars(..., ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8')`.

### 8.1 `layout.php`

Structure globale :

1. Calcule `$currentPath` depuis `$_SERVER['REQUEST_URI']` pour marquer le lien actif.
2. `<head>` :
   - charset, viewport, theme-color ;
   - polices Google (Cormorant Garamond + DM Sans) ;
   - `/css/style.css`.
3. `<aside class="site-sidebar">` :
   - marque + sous-titre ;
   - détection du rôle : `$isAdmin`, `$isManager`, `$isOrderStaff`, `$isClient` ;
   - navigation conditionnelle :
     - Catalogue pour tous ;
     - Tableau de bord pour gestionnaire/admin ;
     - Commandes pour gestionnaire/admin ;
     - Produits et clients pour gestionnaire/admin ;
     - Comptes et rôles pour admin ;
     - Panier pour client ou visiteur ;
     - Mon compte / Mes commandes pour client ;
     - formulaire de déconnexion (POST + CSRF) pour client/staff.
   - notes de bas de sidebar.
4. `<div class="site-main">` :
   - bannière « Vous n’êtes pas connecté » pour les visiteurs ;
   - `.page-content` :
     - si flash : un `<div data-initial-toast>` caché contenant type, message, erreurs JSON, formulaire/id en erreur ;
     - `<?= $content ?>` (vue enfant) ;
   - footer.
5. `#toast-container`.
6. `/js/app.js` en `defer`.

> Le layout est le seul endroit qui affiche les messages flash et les erreurs globales ; le JS les transforme en toasts.

### 8.2 `catalogue.php`

- Section d’introduction.
- Formulaire `GET /` avec :
  - recherche `q` ;
  - type (`bouquet`/`fleur`) ;
  - tri (`nom`/`prix`) ;
  - sens (`asc`/`desc`) ;
  - `data-live-filter` pour la soumission automatique.
- Si aucun produit : état vide.
- Sinon grille de cartes :
  - image ou placeholder avec le nom ;
  - type + nom ;
  - prix : badge promo, ancien prix, prix final ;
  - formulaire « Ajouter au panier » (CSRF, produit_id, quantité 1) ;
  - lien détail.

### 8.3 `produit_detail.php`

- Si `$produit === null` : état vide 404.
- Sinon :
  - fil d’Ariane ;
  - image ou placeholder ;
  - type, nom, description (avec texte par défaut selon le type) ;
  - faits : catégorie, prix catalogue, livraison ;
  - prix avec promo ;
  - formulaire « Ajouter au panier » avec quantité 1–99 ;
  - formulaire « Acheter » (`/commande/achat`) avec quantité ;
  - retour catalogue.
- Les quantités réaffichées utilisent `oldInput` si le produit correspond.

### 8.4 `panier.php`

- Fil d’Ariane + titre.
- Si vide : état vide.
- Sinon :
  - liste des articles :
    - si produit indisponible : message + bouton supprimer ;
    - sinon nom, prix unitaire, formulaire de quantité, sous-total ;
    - formulaire de suppression avec `confirm()` et `confirmer=oui`.
  - récapitulatif :
    - total ;
    - note sur les promotions ;
    - lien « Passer à la commande » si `checkoutEnabled`, sinon message ;
    - retour catalogue.

### 8.5 `commande.php`

- Adresse de livraison affichée + lien modifier.
- Formulaire de paiement :
  - boutons radio `mobile_money` / `cash` ;
  - référence Mobile Money facultative (≤ 100) ;
  - bouton confirmer.
- Récapitulatif des articles + total.
- Note : statut « en attente ».

### 8.6 `profil.php`

- Fil d’Ariane et titre selon `showOrders`.
- Formulaire profil :
  - nom, e-mail, contact, adresse ;
  - champs mot de passe actuels/nouveau/confirmation ;
  - CSRF.
- Si `showOrders` :
  - résumé : nombre de commandes + montant cumulé ;
  - liste des commandes : référence, statut, date, mode de paiement, articles, total.

### 8.7 `connexion.php`

- Formulaire e-mail + mot de passe + CSRF.
- Lien inscription.
- Note sur les comptes d’équipe créés par un admin.

### 8.8 `inscription.php`

- Formulaire nom, e-mail, téléphone, adresse, mot de passe, confirmation.
- CSRF.
- Lien connexion.

### 8.9 `admin_dashboard.php`

- Cartes : total commandes, un compteur par statut, produits actifs, montant total hors annulées.
- Graphique en barres : pourcentage par statut.
- Liens rapides vers commandes, produits, clients, et accès (si admin).

### 8.10 `admin_commandes.php`

- Formulaire de filtre/recherche (`data-live-filter`).
- Tableau : commande, client, date, total, statut, livreur, action.
- Pagination avec conservation des filtres via `http_build_query`.

### 8.11 `admin_commande.php`

- Si commande introuvable : état vide.
- Sinon :
  - infos client (nom, e-mail, adresse avec `nl2br`, date, paiement, référence) ;
  - si `canManageOrders` : formulaire de mise à jour statut + livreur (`data-ajax-form`) ;
  - tableau des articles + total.

### 8.12 `admin_commande_form.php`

- Si aucun client ou produit : état vide avec lien pour créer un client.
- Sinon formulaire :
  - sélection client ;
  - sélection produit (option désactivée si stock < 1) ;
  - quantité 1–99 ;
  - mode de paiement ;
  - référence ;
  - `data-ajax-form`.

### 8.13 `admin_produits.php`

- Filtre/recherche live.
- Formulaire d’ajout (multipart) :
  - nom, type, prix, promo, stock, description, image ;
  - `data-ajax-form`.
- Liste des produits :
  - image éventuelle, nom, type, stock, prix final, badge promo ;
  - formulaire d’édition par produit (multipart) ;
  - formulaire d’archivage avec case de confirmation ;
  - `data-ajax-form` + `data-confirm`.
- Pagination.
- Si admin : section « Produits archivés » avec suppression définitive.

### 8.14 `admin_clients.php`

- Filtre/recherche live + tri (nom, e-mail, date, commandes).
- Tableau : client, contact/adresse, nombre de commandes, date d’inscription, lien fiche.
- Pagination.
- Si admin : comptes archivés + suppression définitive.

### 8.15 `admin_client_detail.php`

- Fiche client : nom, date, e-mail, contact, adresse, nombre de commandes.
- Actions : modifier, archiver (avec confirmation).
- Historique des commandes.

### 8.16 `admin_client_form.php`

- Formulaire partagé création/édition.
- Utilise une closure `$input` pour préremplir avec `oldInput`, puis les données du client, puis une valeur par défaut.
- En édition : champ `client_id` caché, mot de passe facultatif.
- En création : mot de passe obligatoire.

### 8.17 `admin_access.php`

- Formulaire de création d’un compte interne (nom, e-mail, rôle, mot de passe).
- Tableau des membres avec formulaire de changement de rôle.
- `data-ajax-form`.

---

## 9. Le JavaScript `app.js`

Le fichier est une IIFE (fonction immédiatement invoquée) pour ne pas polluer le scope global.

### 9.1 Initialisation

```js
const toastContainer = document.getElementById('toast-container');
if (!toastContainer) return;
```

- Si le conteneur de toasts n’existe pas, le script s’arrête.

### 9.2 `showToast(type, message)`

- Crée un `<div class="toast toast-<type>">`.
- Choisit un type valide parmi `success`, `error`, `info`, `warning` (sinon `info`).
- `role="alert"` pour une erreur, `role="status"` sinon.
- Ajoute :
  - un `<strong>` avec le libellé (« Succès », « Erreur », etc.) ;
  - un `<span>` avec le message ;
  - un bouton `×` qui supprime le toast.
- Suppression automatique après 6 secondes.
- `textContent` est utilisé : pas d’injection HTML.

### 9.3 `showFieldErrors(form, errors)`

- Supprime les anciens `.field-error`.
- Nettoie `aria-invalid` et `aria-describedby` des champs.
- Pour chaque paire `name → message` :
  - trouve le champ par `name` dans `form.elements` ;
  - crée un `<small class="field-error">` avec un id sûr ;
  - l’insère après le champ ;
  - ajoute `aria-invalid="true"` et `aria-describedby`.

### 9.4 `showInitialToast(root = document)`

- Cherche `[data-initial-toast]` (le div caché du layout).
- Parse `data-field-errors` en JSON (objet vide si erreur).
- Détermine le formulaire concerné :
  - `data-error-form="add"` → `.admin-product-form` ;
  - `data-error-form="edit"` + `data-error-id` → la carte `[data-product-card="id"]` puis `.admin-edit-form` ;
  - sinon `.stacked-form`.
- Affiche les erreurs de champ.
- Affiche le toast avec `data-type` et `data-message`.
- Supprime le div initial.

### 9.5 `refreshPageContent(targetUrl)`

C’est ce qui donne l’impression de « single page » après une action admin.

1. Trouve `.page-content`.
2. Construit une URL absolue ; refuse une autre origine (sécurité).
3. `fetch` en GET avec `Accept: text/html` et `credentials: same-origin`.
4. Si la réponse n’est pas OK → erreur.
5. Parse le HTML avec `DOMParser`.
6. Récupère `.page-content` et `.site-sidebar` du nouveau document.
7. Remplace les éléments actuels.
8. Met à jour `document.title`.
9. `history.pushState` si l’URL change.
10. Affiche le toast initial éventuel du nouveau contenu.

### 9.6 `showInitialToast()` au chargement

- Affiche le flash PHP (s’il y en a un) dès le chargement de la page.

### 9.7 Soumission AJAX `[data-ajax-form]`

Écoute `submit` au niveau du document :

1. Vérifie que la cible est un formulaire `data-ajax-form`.
2. Si déjà en cours (`data-submitting`), ignore.
3. Si `data-confirm` : `window.confirm`, sinon annule.
4. `preventDefault`, marque `data-submitting`, désactive le bouton.
5. `fetch(form.action, { method, body: new FormData(form), headers: {Accept: application/json, X-Requested-With: XMLHttpRequest}, credentials: same-origin })`.
6. Parse la réponse JSON.
7. Si `!response.ok || result.ok !== true` :
   - affiche les erreurs de champ ;
   - affiche un toast d’erreur ;
   - ne recharge pas.
8. Sinon :
   - si `result.refresh === true` ou `refreshUrl` : `refreshPageContent`.
   - affiche un toast de succès.
9. `catch` : toast « impossible de communiquer ».
10. `finally` : retire `data-submitting`, réactive le bouton s’il est toujours dans le DOM.

### 9.8 Filtres live

- Sur `input` :
  - uniquement `input[type="search"]` ;
  - formulaire `[data-live-filter]` ;
  - debounce de 350 ms ;
  - `form.requestSubmit()` (ou `form.submit()`).
- Sur `change` :
  - uniquement `HTMLSelectElement` dans un formulaire `[data-live-filter]` ;
  - soumission immédiate.

### 9.9 Protection anti double-soumission

- Écoute `submit` pour les formulaires POST classiques (non AJAX).
- Désactive tous les boutons de soumission et pose `data-submitting`.
- Cela évite les doubles commandes/duplications.

### 9.10 Navigation arrière

- `popstate` : recharge `.page-content` via `refreshPageContent` ; en cas d’échec, `window.location.reload()`.

---

## 10. Le CSS

`public/css/style.css` représente ~34 Ko. Il ne contient pas de logique métier, mais il est important pour l’interface.

- Variables CSS (`:root`) : palette verte, crème, corail, danger, warning, focus.
- Reset léger : `box-sizing`, marges, typographie.
- Layout :
  - sidebar fixe à gauche (`.site-sidebar`) ;
  - contenu principal (`.site-main`, `.main-content`) ;
  - footer.
- Composants :
  - navigation (`.main-nav`, `.nav-link`, `.nav-count`) ;
  - bannière visiteur ;
  - toasts (`.toast`, `.toast-error`, `.toast-warning`, `.toast-close`) ;
  - formulaires (`.filter-form`, `.form-panel`, `.stacked-form`) ;
  - produits (`.product-grid`, `.product-card`, `.product-art`, `.price-row`) ;
  - panier/commande (`.cart-layout`, `.checkout-layout`, `.order-summary`) ;
  - profil et historique ;
  - administration (`.admin-dashboard`, `.admin-table`, `.admin-products`, `.admin-product-card`) ;
  - pagination, états vides, badges promo, statuts.
- Responsive :
  - `@media (max-width: 1000px)` : sidebar compacte ;
  - `@media (max-width: 760px)` : passages en colonnes ;
  - `@media (max-width: 560px)` : ajustements mobiles ;
  - `@media (prefers-reduced-motion: reduce)` : désactive les animations.

---

## 11. Sécurité : ce qui est fait et comment

| Mécanisme | Implémentation |
|---|---|
| **Mots de passe** | `password_hash(..., PASSWORD_DEFAULT)` à la création/modification ; `password_verify` à la connexion. Jamais stockés en clair. |
| **CSRF** | Jeton aléatoire de 32 octets en session, champ caché dans chaque formulaire POST, vérifié par `hash_equals`. Les actions AJAX reçoivent un 419. |
| **Session** | `httponly`, `samesite=Lax`, `secure` si HTTPS, `use_strict_mode`, régénération d’ID à la connexion et à la déconnexion. |
| **Rôles** | Vérifiés à chaque requête depuis la base (`authenticatedIdentity`), pas seulement depuis la session. |
| **Injections SQL** | Requêtes préparées PDO partout ; les colonnes de tri sont whitelistées ; les valeurs dynamiques passent par des paramètres nommés. |
| **XSS** | `htmlspecialchars` avec `ENT_QUOTES | ENT_SUBSTITUTE` sur les sorties HTML ; `textContent` côté JS pour les toasts. |
| **Redirections ouvertes** | `safeLocalPath()` n’accepte qu’un chemin local commençant par un seul `/`. |
| **Upload d’images** | Vérification de l’erreur, de la taille, de `is_uploaded_file`, du MIME réel via `getimagesize`, whitelist JPEG/PNG/WebP, nom aléatoire, dossier dédié. |
| **Traversée de chemin** | `productImagePath` et `deleteProductImage` vérifient que le chemin est exactement `uploads/produits/<basename>`. |
| **Suppressions** | Archivage logique par défaut ; suppression physique réservée admin et bloquée si historique de commandes. |
| **Transactions** | Création de commande et mise à jour de statut/stock dans des transactions avec rollback. |
| **Stock** | Décrémentation conditionnelle `stock >= quantité` + vérification `rowCount()`. |
| **Dernier admin** | Impossible de retirer son propre rôle admin ou de supprimer le dernier admin. |
| **Double soumission** | Désactivation des boutons + verrou `data-submitting`. |

---

## 12. Parcours complets de bout en bout

### 12.1 Inscription d’un client

1. `GET /inscription` → `ClientController::registerForm` → vue `inscription`.
2. L’utilisateur soumet `POST /inscription`.
3. `register()` vérifie le CSRF.
4. Validation des champs.
5. `UserModel::create` avec hash bcrypt.
6. Flash succès + redirection `/connexion`.
7. `GET /connexion` consomme le flash et l’affiche en toast.

### 12.2 Connexion

1. `POST /connexion` → CSRF.
2. `findByEmail`.
3. `password_verify`.
4. `session_regenerate_id(true)`.
5. Session `client` remplie.
6. Redirection vers `/profil` (client), `/admin` (staff), ou la page demandée avant connexion.

### 12.3 Ajout au panier puis commande

1. `POST /panier/ajouter` → CSRF → validation → `CartModel::add`.
2. `GET /panier` → lecture session → produits → total.
3. `GET /commande` → `requireClient` → `checkoutItems`.
4. `POST /commande` → CSRF → validation paiement → `OrderModel::create` :
   - transaction ;
   - vérification adresse ;
   - vérification et décrémentation du stock ;
   - insertion commande + lignes ;
   - commit.
5. Panier vidé (ou achat direct supprimé).
6. Flash succès + `/profil` où la commande apparaît.

### 12.4 Achat direct

1. `POST /commande/achat` → validation produit/quantité.
2. `$_SESSION['achat_direct']` rempli.
3. `requireClient('/commande')`.
4. `GET /commande` → `checkoutItems` détecte l’achat direct et ignore le panier.
5. `POST /commande` → commande créée.
6. `achat_direct` supprimé ; le panier existant reste intact.

### 12.5 Mise à jour d’une commande par le staff

1. `GET /admin/commandes/{ref}` → fiche.
2. Formulaire AJAX `POST /admin/commandes/modifier`.
3. CSRF + validation.
4. `OrderModel::updateStatus` :
   - transaction ;
   - si annulation → restock ;
   - mise à jour statut + livreur.
5. Réponse JSON `{ok:true, refreshUrl:...}`.
6. `app.js` recharge `.page-content` sans rechargement complet et affiche un toast.

### 12.6 Ajout d’un produit avec image

1. `POST /admin/produits/ajouter` (multipart) → CSRF.
2. Validation des champs.
3. `storeProductImage` : contrôle + déplacement dans `public/uploads/produits`.
4. `ProductModel::create`.
5. Si échec SQL → suppression de l’image déjà déplacée.
6. Réponse JSON succès ou flash + redirection.

### 12.7 Suppression d’un produit

- Gestionnaire : `POST /admin/produits/supprimer` → `actif=0`, `deleted_at` → archivage.
- Admin : `POST /admin/produits/supprimer-definitivement` → uniquement si déjà archivé → `DELETE` + suppression de l’image.
- Les lignes de commande gardent `nom_produit` et `prix_unitaire`.

### 12.8 Gestion des rôles

1. Admin crée un compte interne (`gestionnaire` ou `admin`).
2. Admin peut changer le rôle.
3. Impossible de se retirer soi-même le rôle admin.
4. Impossible de retirer le dernier admin.
5. Le changement prend effet à la requête suivante grâce au rechargement depuis la base.

---

## 13. Points d’attention, incohérences et code mort

Ce ne sont pas forcément des bugs bloquants, mais des points à connaître.

1. **`ClientController::register()`** : dans le `catch` de doublon d’e-mail, `setFlash` est appelé avec 5 arguments alors que sa signature en accepte 4. Le 5e est ignoré par PHP (les fonctions utilisateur acceptent les arguments en trop), mais c’est une redondance à nettoyer.
2. **Taille d’image** : `2 * 1024 * 1204` au lieu de `2 * 1024 * 1024`. La limite réelle est donc ~2,4 Mo, pas 2 Mo.
3. **`OrderModel::findByReference()`** : charge toutes les commandes puis filtre en PHP. Une requête `WHERE reference = :reference` serait plus efficace.
4. **Filtre `roleFilter === 'client'`** dans `OrderModel::loadOrders()` : ne prend que `role = 'client'`, alors que le reste de l’application traite `utilisateur` comme un client. Incohérence si des comptes `utilisateur` existent.
5. **`database.php`** : `Schema.sql` est exécuté à chaque requête. C’est idempotent mais inutile en production ; préférer une migration unique.
6. **Deux fichiers `petal.db`** : `fleurs-test/petal.db` (utilisé) et `fleurs-test/database/petal.db` (non utilisé par la config). Le second est probablement un reste.
7. **`data/*.json` et `Connexion_Demo`** : legacy. Les identifiants `@tianapetals.test` ne correspondent pas au seed actuel (`@fleur.test`). Le seed correspond bien à `FleurDemo2026!`.
8. **`config/app.php`** : chemin `services` déclaré mais dossier absent/non utilisé.
9. **`UserModel::updateProfile()` / `updatePassword()` / `countClients()` / `hasOrders()`** : présents mais peu ou pas utilisés par les contrôleurs actuels (le profil fait son propre UPDATE, etc.).
10. **`AdminController::queryString()`** et **`ClientManagementController::queryString()`** et **`AdminAccessController::queryString()`** : redéfinitions locales identiques à la méthode protégée du parent. Redondance.
11. **`AdminController::deleteProduct()`** : lit `image_path` mais ne l’utilise pas. L’image reste sur disque après archivage (supprimée seulement à la suppression définitive).
12. **`ClientController::saveProfile()`** : écrit directement en SQL au lieu d’utiliser `UserModel`, ce qui duplique la logique.
13. **Pas d’autoload PSR-4** pour les classes du projet : chaque nouvelle classe doit être ajoutée manuellement dans `bootstrap.php`.
14. **Pas de protection de type `Content-Type`** sur les réponses JSON au-delà du header ; correct, mais à garder en tête.
15. **`Connexion_Demo`** n’est pas un fichier PHP : c’est un simple fichier texte d’identifiants.

---

## 14. Fichiers annexes / historiques

| Fichier | Rôle |
|---|---|
| `README.md` | Documentation d’installation, rôles, données, parcours. |
| `composer.json` / `composer.lock` | Dépendance FlightPHP. |
| `Flightphp-Avancement-20260712.md` | Suivi pédagogique du binôme (à remplir/rendre). |
| `Connexion_Demo` | Anciens identifiants de démonstration (legacy). |
| `data/produits.json` | Ancien catalogue JSON (non lu). |
| `data/comptes.json` | Anciens comptes JSON (non lus). |
| `data/commandes.json` | Anciennes commandes JSON (vide). |
| `database/petal.db` | Base alternative non utilisée par `config/database.php`. |
| `petal.db` | Base SQLite réellement utilisée. |
| `public/uploads/produits/*` | Images produits. |
| `vendor/` | FlightPHP + Composer (dépendances). |

---

## Résumé ultra-court

- `public/index.php` → `bootstrap.php` → PDO SQLite + session + classes + routes → `Flight::start()`.
- Les **contrôleurs** valident les entrées, vérifient CSRF/rôles, appellent les **modèles**, puis rendent une **vue** dans `layout.php`.
- Les **modèles** contiennent tout le SQL : utilisateurs, produits, commandes, panier.
- La **sécurité** repose sur : mots de passe hashés, CSRF, sessions durcies, requêtes préparées, échappement HTML, contrôle de rôle en base, validation des uploads, transactions et soft delete.
- Le **JS** gère les toasts, les erreurs de champ, les formulaires AJAX, le rafraîchissement partiel de page et les filtres live.
- Les **points à corriger** principaux : limite d’image (1204), filtre `roleFilter` client/utilisateur, exécution du schéma à chaque requête, redondances de code, fichiers legacy trompeurs.
