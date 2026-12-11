PRAGMA foreign_keys = ON;

-- Les tables de référence (role, categorie, mode_paiement, statut_commande)
-- sont déjà remplies par schema.sql. Ce fichier ne contient que les données de démonstration.
-- À exécuter après schema.sql.

-- ---------- UTILISATEURS DE DEMONSTRATION ----------
INSERT OR IGNORE INTO utilisateur
    (id_role, nom, email, telephone, adresse_livraison, mot_de_passe)
VALUES
    (
        (SELECT id_role FROM role WHERE code = 'ADMIN'),
        'Administration Tiana Petals',
        'admin@tianapetals.test',
        '+261 34 00 000 01',
        'Adresse de démonstration, Antananarivo',
        '$2y$12$wUMF2ecqL0IrtWP2e8Df4ec8fS.V/3i8egjfelPkozt6U8ozcIP2G'
    ),
    (
        (SELECT id_role FROM role WHERE code = 'CLIENT'),
        'Client Démonstration',
        'client@tianapetals.test',
        '+261 34 00 000 02',
        'Lot II M 24, Antananarivo (adresse de démonstration)',
        '$2y$12$wUMF2ecqL0IrtWP2e8Df4ec8fS.V/3i8egjfelPkozt6U8ozcIP2G'
    );

-- ---------- CLIENT ----------
INSERT OR IGNORE INTO client (id_utilisateur)
SELECT id_utilisateur
FROM utilisateur
WHERE email = 'client@tianapetals.test';

-- ---------- LIVREURS ----------
INSERT OR IGNORE INTO livreur (nom, actif)
VALUES ('Marouane', 1), ('Tsiry', 1), ('Rivelio', 1);

-- ---------- PRODUITS ----------
INSERT INTO produit (id_categorie, nom, prix, promo, stock, image_path, description)
SELECT (SELECT id_categorie FROM categorie WHERE code = 'BOUQUET'),
       'Bouquet de lys', 39.90, 0, 12,
       'uploads/produits/bouquet-lys.jpg',
       'Bouquet de lys préparé avec soin.'
WHERE NOT EXISTS (SELECT 1 FROM produit WHERE nom = 'Bouquet de lys');

INSERT INTO produit (id_categorie, nom, prix, promo, stock, image_path, description)
SELECT (SELECT id_categorie FROM categorie WHERE code = 'BOUQUET'),
       'Bouquet de roses', 49.90, 20, 18,
       'uploads/produits/bouquet-roses.jpg',
       'Bouquet de roses, avec une remise de 20 %.'
WHERE NOT EXISTS (SELECT 1 FROM produit WHERE nom = 'Bouquet de roses');

INSERT INTO produit (id_categorie, nom, prix, promo, stock, image_path, description)
SELECT (SELECT id_categorie FROM categorie WHERE code = 'FLEUR'),
       'Tournesols à l’unité', 5.50, 0, 40,
       'uploads/produits/tournesols-unite.jpg',
       'Tournesol vendu à l’unité.'
WHERE NOT EXISTS (SELECT 1 FROM produit WHERE nom = 'Tournesols à l’unité');

INSERT INTO produit (id_categorie, nom, prix, promo, stock, image_path, description)
SELECT (SELECT id_categorie FROM categorie WHERE code = 'FLEUR'),
       'Tulipes à l’unité', 3.50, 10, 50,
       'uploads/produits/tulipes-unite.jpg',
       'Tulipe vendue à l’unité, avec une remise de 10 %.'
WHERE NOT EXISTS (SELECT 1 FROM produit WHERE nom = 'Tulipes à l’unité');

INSERT INTO produit (id_categorie, nom, prix, promo, stock, image_path, description)
SELECT (SELECT id_categorie FROM categorie WHERE code = 'BOUQUET'),
       'Bouquet de tulipes', 29.90, 15, 15,
       'uploads/produits/bouquet-tulipes.jpg',
       'Bouquet de tulipes fraîches.'
WHERE NOT EXISTS (SELECT 1 FROM produit WHERE nom = 'Bouquet de tulipes');

INSERT INTO produit (id_categorie, nom, prix, promo, stock, image_path, description)
SELECT (SELECT id_categorie FROM categorie WHERE code = 'BOUQUET'),
       'Bouquet lys + rose + orchidée', 64.90, 50, 8,
       'uploads/produits/bouquet-lys-rose-orchidee.jpg',
       'Composition de lys, roses et orchidées, en promotion à -50 %.'
WHERE NOT EXISTS (SELECT 1 FROM produit WHERE nom = 'Bouquet lys + rose + orchidée');

-- ---------- COMMANDES ----------
INSERT INTO commande
    (reference, id_client, id_livreur, id_mode_paiement, id_statut,
     adresse_livraison, paiement_reference, montant_total)
VALUES
    (
        'TP-DEMO-2026-001',
        (SELECT c.id_client FROM client c
         JOIN utilisateur u ON u.id_utilisateur = c.id_utilisateur
         WHERE u.email = 'client@tianapetals.test'),
        (SELECT id_livreur FROM livreur WHERE nom = 'Marouane'),
        (SELECT id_mode_paiement FROM mode_paiement WHERE code = 'MOBILE_MONEY'),
        (SELECT id_statut FROM statut_commande WHERE code = 'EN_COURS'),
        'Lot II M 24, Antananarivo (adresse de démonstration)',
        'DEMO-MM-001',
        82.99
    ),
    (
        'TP-DEMO-2026-002',
        (SELECT c.id_client FROM client c
         JOIN utilisateur u ON u.id_utilisateur = c.id_utilisateur
         WHERE u.email = 'client@tianapetals.test'),
        NULL,
        (SELECT id_mode_paiement FROM mode_paiement WHERE code = 'CASH'),
        (SELECT id_statut FROM statut_commande WHERE code = 'EN_ATTENTE'),
        'Lot II M 24, Antananarivo (adresse de démonstration)',
        NULL,
        43.45
    )
ON CONFLICT(reference) DO UPDATE SET
    id_client          = excluded.id_client,
    id_livreur         = excluded.id_livreur,
    id_mode_paiement   = excluded.id_mode_paiement,
    id_statut          = excluded.id_statut,
    adresse_livraison  = excluded.adresse_livraison,
    paiement_reference = excluded.paiement_reference,
    montant_total      = excluded.montant_total;

INSERT INTO historique_statut_commande (id_commande, id_statut, date_changement)
SELECT c.id_commande, c.id_statut, c.date_creation
FROM commande AS c
WHERE NOT EXISTS (
    SELECT 1
    FROM historique_statut_commande AS h
    WHERE h.id_commande = c.id_commande
);
