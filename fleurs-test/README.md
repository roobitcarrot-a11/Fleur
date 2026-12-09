# Fleur

Application de boutique de fleurs développée avec PHP 8.3, Flight et PDO SQLite.

## Installation locale

1. Installer les dépendances depuis `fleurs-test` avec `composer install`.
2. Vérifier que les extensions PHP `pdo_sqlite` et `pdo` sont activées.
3. Lancer le serveur de développement : `php -S localhost:8000 -t public`.

Le point d’entrée `public/index.php` charge `config/bootstrap.php`. Les routes sont déclarées dans `config/routes.php`.

La connexion PDO SQLite est centralisée dans `config/database.php`. Au premier lancement, elle crée `petal.db`, exécute `database/Schema.sql` et active les clés étrangères. Pour charger les exemples, exécuter ensuite `sqlite3 petal.db ".read database/seed.sql"`. Cette base est destinée au développement local.

Le compte de démonstration administrateur créé par le seed est `admin@fleur.test` avec le mot de passe `FleurDemo2026!`. Changez-le avant tout déploiement.

## Rôles et autorisations

| Profil | Accès |
| --- | --- |
| Visiteur (non connecté) | Catalogue, inscription et connexion |
| Utilisateur / client | Panier, commandes personnelles, profil et historique propre |
| Gestionnaire | Tableau de bord, saisie/gestion/annulation des commandes, produits et clients |
| Administrateur | Droits du gestionnaire, gestion des rôles et suppressions définitives autorisées |

Le rôle visiteur est représenté par une absence de session et n’est pas enregistré en base. Les rôles internes ne peuvent pas être choisis lors d’une inscription publique. Les routes sensibles vérifient le rôle depuis la base à chaque requête ; les changements de droits prennent donc effet dès la requête suivante. Le dernier compte administrateur et le rôle de l’administrateur connecté ne peuvent pas être retirés depuis l’écran des rôles.

## Données

- `utilisateurs` contient directement les comptes client et équipe, avec leur rôle.
- `categories` définit les types de produits (`bouquet`, `fleur`), référencés par `produits.categorie_id`.
- `produits` contient prix, promotion, stock et image.
- `commandes` est rattachée directement à un utilisateur ; `commande_articles` conserve les noms et prix unitaires au moment de l’achat. Le total est recalculé depuis les lignes.
- `livreurs` référence les livreurs attribués aux commandes.
- Les tables métier utilisent `deleted_at` pour l’archivage logique. Les relations d’historique sont conservées ; les suppressions définitives sont réservées à l’administration.

`Schema.sql` peut être exécuté plusieurs fois. Si vous possédez une ancienne base issue d’un schéma différent, sauvegardez-la puis créez une nouvelle base avec ce schéma avant de charger le seed.

## Parcours principaux

- Inscription client : `/inscription`; création et connexion d’un compte membre : `/connexion`.
- Administration des commandes : `/admin/commandes`; les employés peuvent saisir une commande depuis cet écran.
- Gestion des produits : `/admin/produits`.
- Gestion des clients : `/admin/clients` (liste paginée, recherche, fiche, création, modification et suppression confirmée).
- Gestion des comptes internes : `/admin/acces`, réservé aux administrateurs.
- Le profil client permet la modification des informations et le changement de mot de passe après vérification de l’ancien mot de passe.

Les mutations d’administration renvoient du JSON aux formulaires asynchrones. Le navigateur met à jour la vue et affiche un toast sans rechargement complet.
