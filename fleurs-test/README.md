# Tiana Petals

Application de boutique de fleurs développée avec PHP 8.3, Flight et PDO/SQLite.

## Installation locale

1. Installer les dépendances Composer avec `composer install`.
2. Vérifier que l’extension PHP `pdo_sqlite` est activée.
3. Lancer le serveur de développement : `php -S localhost:8000 -t public`.

Le point d’entrée `public/index.php` charge `config/bootstrap.php` pour initialiser l’application. Les routes sont déclarées dans `config/routes.php`.

Pour une explication détaillée du fonctionnement de Flight, des routes, contrôleurs, modèles, vues et de l’API, consulter [EXPLICATION-CODE.md](EXPLICATION-CODE.md).

La connexion PDO est centralisée dans `config/database.php` et utilise `database/petal.db`. Le schéma et les données de démonstration sont définis dans `database/sql/Schema.sql` et `database/sql/seed.sql`. Les mots de passe des comptes sont stockés avec `password_hash()` et vérifiés avec `password_verify()`.

La page « Mot de passe oublié » envoie un lien valable 30 minutes. Pour que les courriels arrivent, configurez un relais de messagerie pour PHP et définissez `APP_BASE_URL` et `MAIL_FROM` dans l’environnement du serveur. Le serveur PHP local affiche un lien de développement sur la page si l’envoi échoue. Exemple : `APP_BASE_URL=http://localhost:8000 MAIL_FROM=no-reply@localhost php -S localhost:8000 -t public`. La table des jetons pour une base existante s’ajoute avec `sqlite3 database/petal.db < database/sql/20261211-password-reset.sql`.

L’inscription client envoie un lien de vérification valable 24 heures. Le jeton est stocké sous forme d’empreinte SHA-256, expire après usage et les renvois sont limités à trois par période de 15 minutes. Un compte client non vérifié ne peut pas ouvrir son espace. Sur une base existante, ajouter le champ avec `sqlite3 database/petal.db < database/sql/migration_email.sql`, puis la table des jetons avec `sqlite3 database/petal.db < database/sql/migration_email_verifications.sql`. En local, le lien est affiché sur `/verification-email` si le serveur ne peut pas envoyer de courriel.

Le changement d’adresse e-mail se demande depuis le profil. L’adresse actuelle reste enregistrée jusqu’à confirmation du lien envoyé à la nouvelle adresse. Sur une base existante, créer le stockage des demandes avec `sqlite3 database/petal.db < database/sql/migration_changement_email.sql`.

Le tableau de bord affiche les alertes calculées par SQLite : stock bas quand `stock <= 5` (seuil modifiable avec `LOW_STOCK_THRESHOLD`) et commande en retard quand elle reste « En attente » depuis au moins 48 heures (délai modifiable avec `ORDER_OVERDUE_HOURS`). Chaque alerte ouvre la liste correspondante filtrée.

Les utilisateurs connectés peuvent choisir le français ou l’anglais et activer/désactiver les notifications d’activité depuis `/preferences`. Ces préférences sont enregistrées dans `preference_utilisateur` et suivent le compte entre navigateurs. Sur une base existante, exécuter `sqlite3 database/petal.db < database/sql/migration_preferences_utilisateur.sql`. La désactivation masque les messages de succès et d’information ; les erreurs et alertes de sécurité restent affichées.

Les formulaires POST affichent l’état hors ligne, conservent les valeurs saisies et proposent une nouvelle tentative après une erreur réseau. Chaque tentative côté navigateur porte un identifiant conservé dans la session serveur ; une répétition du même identifiant est refusée afin d’éviter de créer une commande ou un élément en double si la première réponse s’est perdue.

Pour ajouter le suivi des statuts à une base existante, exécuter `sqlite3 database/petal.db < database/statutCommande.sql`. Ce script conserve les lignes déjà présentes dans `statut_commande`, crée `historique_statut_commande` et initialise l’historique des commandes existantes.

Pour activer la suppression logique et l’historique des produits sur une base existante, exécuter une seule fois `sqlite3 database/petal.db < database/migra.sql`. Si cette ancienne migration avait déjà été appliquée avant l’ajout de la suppression définitive, exécuter aussi une seule fois `sqlite3 database/petal.db < database/migra_suppression_definitive.sql`. Une nouvelle base reçoit le schéma complet depuis `database/Schema.sql`.

Comptes de démonstration : `admin@tianapetals.test` (administrateur) et `client@tianapetals.test` (client), avec le mot de passe `password`.

## Rôles et autorisations

| Profil | Accès |
| --- | --- |
| Visiteur (non connecté) | Catalogue, inscription et connexion |
| Client | Panier, commande, profil et historique personnels |
| Utilisateur (équipe) | Saisie, consultation et suivi des commandes |
| Gestionnaire | Tableau de bord, commandes, produits/promotions et gestion des clients |
| Administrateur | Droits du gestionnaire et création/attribution des rôles internes |

Le rôle visiteur est représenté par une absence de session et n’est pas enregistré en base. Les rôles internes ne peuvent pas être choisis lors d’une inscription publique. Les routes sensibles vérifient le rôle depuis la base à chaque requête ; les changements de droits prennent donc effet dès la requête suivante. Le dernier compte administrateur et le rôle de l’administrateur connecté ne peuvent pas être retirés depuis l’écran des rôles.

## Données

- `utilisateur` contient les identifiants et coordonnées ; `role` associe chaque compte à un rôle.
- `client` associe un profil client à un compte utilisateur.
- `categorie` définit les types de produits, référencés par `produit`.
- `commande` relie un client à une commande ; `commande_article` conserve les lignes et les prix au moment de l’achat.
- `statut_commande` conserve les statuts disponibles ; `historique_statut_commande` enregistre le statut initial et les changements suivants, leur date et l’utilisateur qui les a effectués.
- `action_produit` et `historique_produit` enregistrent la création, les modifications et les suppressions de produits. Un produit retiré du catalogue reste en base avec `actif = 0` et sa date dans `deleted_at`. Une suppression définitive par un administrateur retire la ligne produit, mais conserve les snapshots d’historique et de commande avec une référence produit à `NULL`.
- `livreur` et `mode_paiement` référencent les livreurs et les modes de paiement.

Le script SQL conserve les données existantes et ajoute les rôles, catégories et relations requises. Effectuer une sauvegarde de la base avant toute mise à niveau.

## Parcours principaux

- Inscription client : `/inscription`; création et connexion d’un compte membre : `/connexion`.
- Administration des commandes : `/admin/commandes`; les employés peuvent saisir une commande depuis cet écran.
- Gestion des produits : `/admin/produits`.
- Corbeille des produits retirés : `/admin/corbeille` (gestionnaire et administrateur). La restauration est permise aux deux rôles ; la suppression définitive est réservée à l’administrateur et inscrite au journal d’audit.
- Gestion des clients : `/admin/clients` (liste paginée, recherche, fiche, création, modification et suppression confirmée).
- Gestion des comptes internes : `/admin/acces`, réservé aux administrateurs.
- Le profil client permet la modification des informations et le changement de mot de passe après vérification de l’ancien mot de passe.
- La récupération du mot de passe commence sur `/mot-de-passe-oublie` et utilise un lien à usage unique.

Les mutations d’administration renvoient du JSON aux formulaires asynchrones. Le navigateur met à jour la vue et affiche un toast sans rechargement complet.
