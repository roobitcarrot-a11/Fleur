# Fleur
Modif :
Gnenration de seed.sdl et suppresion de Schema.sql

![alt text](image.png) : UserModel

![alt text](image-1.png) OrderModel

![alt text](image-2.png)  Base controller

Creation de bouton supprimer definitivement


Compte rendu
Le projet utilise maintenant SQLite de façon cohérente : les commandes enregistrent le prix unitaire et recalculent leur total depuis les prix actuels. La création déduit le stock dans une transaction ; l’annulation le restaure une seule fois. Une commande annulée ne peut pas être réouverte.

Fichiers modifiés ou créés :
- Base de données : Schema.sql, seed.sql.
- Configuration et routes : database.php, bootstrap.php, app.php, routes.php.
- Modèles : UserModel.php, ProductModel.php, OrderModel.php.
- Contrôleurs : BaseController.php, CatalogueController.php,ClientController.php, AdminController.php, ClientManagementController.php, AdminAccessController.php.
- Vues : layout.php, catalogue.php, profil.php, admin_commande.php, admin_commandes.php, admin_produits.php, admin_clients.php, admin_client_detail.php, admin_access.php.
- Interface et documentation : app.js, style.css, README.md.
- Service JSON retiré : JsonStore.php.

Vérifications effectuées :
- Vérification syntaxique PHP sur les fichiers de l’application, de la configuration et de public, ainsi que 
node --check sur le JavaScript : réussies.

- Test SQLite en mémoire : total et prix enregistrés, déduction/restauration du stock, annulation répétée, refus de réouverture et rollback d’une commande avec stock insuffisant : réussis. PRAGMA foreign_key_check ne signale aucune violation.
Serveur local : réponse HTTP 200.

- À tester manuellement :
Dans le navigateur, vérifier les parcours d’inscription/connexion, les restrictions de rôles et la modification du profil ; les navigations visiteur/client/admin ; les formulaires avec erreurs, saisie conservée et protection contre le double envoi ; les recherches, filtres et tris avec paramètres URL ; les notifications AJAX et l’affichage responsive. Vérifier également une commande puis son annulation depuis l’interface et confirmer les stocks affichés.