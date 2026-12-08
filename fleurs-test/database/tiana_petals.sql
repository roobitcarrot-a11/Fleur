SET NAMES utf8mb4;

CREATE DATABASE IF NOT EXISTS tiana_petals
    CHARACTER SET utf8mb4
    COLLATE utf8mb4_unicode_ci;

USE tiana_petals;

SET FOREIGN_KEY_CHECKS = 0;

CREATE TABLE IF NOT EXISTS utilisateurs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nom VARCHAR(120) NOT NULL,
    email VARCHAR(180) NOT NULL,
    telephone VARCHAR(40) NOT NULL,
    adresse_livraison TEXT NOT NULL,
    mot_de_passe VARCHAR(255) NOT NULL,
    `role` ENUM('client', 'utilisateur', 'gestionnaire', 'admin') NOT NULL DEFAULT 'client',
    date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_modification DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_utilisateurs_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS clients (
    utilisateur_id INT UNSIGNED NOT NULL,
    date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (utilisateur_id),
    CONSTRAINT fk_clients_utilisateur
        FOREIGN KEY (utilisateur_id) REFERENCES utilisateurs (id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS categories (
    slug ENUM('bouquet', 'fleur') NOT NULL,
    nom VARCHAR(100) NOT NULL,
    date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (slug),
    UNIQUE KEY uq_categories_nom (nom)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS produits (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nom VARCHAR(150) NOT NULL,
    `type` ENUM('bouquet', 'fleur') NOT NULL,
    prix DECIMAL(10, 2) NOT NULL,
    promo TINYINT UNSIGNED NOT NULL DEFAULT 0,
    stock INT UNSIGNED NOT NULL DEFAULT 0,
    image_path VARCHAR(255) NULL DEFAULT NULL,
    description TEXT NULL,
    actif TINYINT(1) NOT NULL DEFAULT 1,
    date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_modification DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    KEY idx_produits_type (`type`),
    KEY idx_produits_promo (promo),
    CONSTRAINT fk_produits_categorie
        FOREIGN KEY (`type`) REFERENCES categories (slug)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT chk_produits_prix CHECK (prix > 0),
    CONSTRAINT chk_produits_promo CHECK (promo BETWEEN 0 AND 90)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS livreurs (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    nom VARCHAR(100) NOT NULL,
    actif TINYINT(1) NOT NULL DEFAULT 1,
    date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_livreurs_nom (nom)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS commandes (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    `reference` VARCHAR(40) NOT NULL,
    utilisateur_id INT UNSIGNED NOT NULL,
    livreur_id INT UNSIGNED NULL DEFAULT NULL,
    adresse_livraison TEXT NOT NULL,
    paiement_mode ENUM('mobile_money', 'cash') NOT NULL,
    paiement_reference VARCHAR(120) NULL DEFAULT NULL,
    montant_total DECIMAL(10, 2) NOT NULL,
    statut ENUM('en attente', 'en cours', 'livré', 'annulé') NOT NULL DEFAULT 'en attente',
    date_creation DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_modification DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
    PRIMARY KEY (id),
    UNIQUE KEY uq_commandes_reference (`reference`),
    KEY idx_commandes_utilisateur_id (utilisateur_id),
    KEY idx_commandes_livreur_id (livreur_id),
    KEY idx_commandes_statut (statut),
    KEY idx_commandes_date_creation (date_creation),
    CONSTRAINT fk_commandes_client
        FOREIGN KEY (utilisateur_id) REFERENCES clients (utilisateur_id)
        ON DELETE RESTRICT ON UPDATE CASCADE,
    CONSTRAINT fk_commandes_livreur
        FOREIGN KEY (livreur_id) REFERENCES livreurs (id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_commandes_montant CHECK (montant_total >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS commande_articles (
    id INT UNSIGNED NOT NULL AUTO_INCREMENT,
    commande_id INT UNSIGNED NOT NULL,
    produit_id INT UNSIGNED NULL DEFAULT NULL,
    nom_produit VARCHAR(150) NOT NULL,
    prix_unitaire DECIMAL(10, 2) NOT NULL,
    quantite INT UNSIGNED NOT NULL,
    PRIMARY KEY (id),
    KEY idx_commande_articles_commande_id (commande_id),
    KEY idx_commande_articles_produit_id (produit_id),
    CONSTRAINT fk_commande_articles_commande
        FOREIGN KEY (commande_id) REFERENCES commandes (id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_commande_articles_produit
        FOREIGN KEY (produit_id) REFERENCES produits (id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT chk_commande_articles_quantite CHECK (quantite > 0),
    CONSTRAINT chk_commande_articles_prix CHECK (prix_unitaire >= 0)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;

ALTER TABLE utilisateurs
    MODIFY `role` ENUM('client', 'utilisateur', 'gestionnaire', 'admin') NOT NULL DEFAULT 'client';

INSERT IGNORE INTO categories (slug, nom)
VALUES ('bouquet', 'Bouquet'), ('fleur', 'Fleur à l’unité');

INSERT IGNORE INTO utilisateurs
    (nom, email, telephone, adresse_livraison, mot_de_passe, `role`)
VALUES
    (
        'Administration Tiana Petals',
        'admin@tianapetals.test',
        '+261 34 00 000 01',
        'Adresse de démonstration, Antananarivo',
        '$2y$10$b5lgrBbyIm7VEqxg9w5nou5d4p6CNlSEenrM72bMbOiXlpisj5Yvy',
        'admin'
    ),
    (
        'Client Démonstration',
        'client@tianapetals.test',
        '+261 34 00 000 02',
        'Lot II M 24, Antananarivo (adresse de démonstration)',
        '$2y$10$kAutB0YqlA4GhlOudK/UMOOlsl3cV6itKsBVOgLVIMgsn/RfJF0fa',
        'client'
    );

INSERT IGNORE INTO clients (utilisateur_id)
SELECT id
FROM utilisateurs
WHERE `role` = 'client';

DELIMITER //
DROP PROCEDURE IF EXISTS tiana_petals_ensure_relationships//
CREATE PROCEDURE tiana_petals_ensure_relationships()
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM information_schema.REFERENTIAL_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA = DATABASE()
          AND TABLE_NAME = 'produits'
          AND CONSTRAINT_NAME = 'fk_produits_categorie'
    ) THEN
        ALTER TABLE produits
            ADD CONSTRAINT fk_produits_categorie
            FOREIGN KEY (`type`) REFERENCES categories (slug)
            ON DELETE RESTRICT ON UPDATE CASCADE;
    END IF;

    IF EXISTS (
        SELECT 1
        FROM information_schema.REFERENTIAL_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA = DATABASE()
          AND TABLE_NAME = 'commandes'
          AND CONSTRAINT_NAME = 'fk_commandes_utilisateur'
          AND REFERENCED_TABLE_NAME = 'utilisateurs'
    ) THEN
        ALTER TABLE commandes DROP FOREIGN KEY fk_commandes_utilisateur;
    END IF;

    IF NOT EXISTS (
        SELECT 1
        FROM information_schema.REFERENTIAL_CONSTRAINTS
        WHERE CONSTRAINT_SCHEMA = DATABASE()
          AND TABLE_NAME = 'commandes'
          AND CONSTRAINT_NAME = 'fk_commandes_client'
    ) THEN
        ALTER TABLE commandes
            ADD CONSTRAINT fk_commandes_client
            FOREIGN KEY (utilisateur_id) REFERENCES clients (utilisateur_id)
            ON DELETE RESTRICT ON UPDATE CASCADE;
    END IF;
END//
CALL tiana_petals_ensure_relationships()//
DROP PROCEDURE tiana_petals_ensure_relationships//
DELIMITER ;

INSERT IGNORE INTO livreurs (nom, actif)
VALUES ('Marouane', 1), ('Tsiry', 1), ('Rivelio', 1);

INSERT INTO produits (nom, `type`, prix, promo, stock, image_path, description)
SELECT 'Bouquet de lys', 'bouquet', 39.90, 0, 12,
       'uploads/produits/bouquet-lys.jpg',
       'Bouquet de lys préparé avec soin.'
WHERE NOT EXISTS (SELECT 1 FROM produits WHERE nom = 'Bouquet de lys');

INSERT INTO produits (nom, `type`, prix, promo, stock, image_path, description)
SELECT 'Bouquet de roses', 'bouquet', 49.90, 20, 18,
       'uploads/produits/bouquet-roses.jpg',
       'Bouquet de roses, avec une remise de 20 %.'
WHERE NOT EXISTS (SELECT 1 FROM produits WHERE nom = 'Bouquet de roses');

INSERT INTO produits (nom, `type`, prix, promo, stock, image_path, description)
SELECT 'Tournesols à l’unité', 'fleur', 5.50, 0, 40,
       'uploads/produits/tournesols-unite.jpg',
       'Tournesol vendu à l’unité.'
WHERE NOT EXISTS (SELECT 1 FROM produits WHERE nom = 'Tournesols à l’unité');

INSERT INTO produits (nom, `type`, prix, promo, stock, image_path, description)
SELECT 'Tulipes à l’unité', 'fleur', 3.50, 10, 50,
       'uploads/produits/tulipes-unite.jpg',
       'Tulipe vendue à l’unité, avec une remise de 10 %.'
WHERE NOT EXISTS (SELECT 1 FROM produits WHERE nom = 'Tulipes à l’unité');

INSERT INTO produits (nom, `type`, prix, promo, stock, image_path, description)
SELECT 'Bouquet de tulipes', 'bouquet', 29.90, 15, 15,
       'uploads/produits/bouquet-tulipes.jpg',
       'Bouquet de tulipes fraîches.'
WHERE NOT EXISTS (SELECT 1 FROM produits WHERE nom = 'Bouquet de tulipes');

INSERT INTO produits (nom, `type`, prix, promo, stock, image_path, description)
SELECT 'Bouquet lys + rose + orchidée', 'bouquet', 64.90, 50, 8,
       'uploads/produits/bouquet-lys-rose-orchidee.jpg',
       'Composition de lys, roses et orchidées, en promotion à -50 %.'
WHERE NOT EXISTS (SELECT 1 FROM produits WHERE nom = 'Bouquet lys + rose + orchidée');

SET @client_demo_id := (
    SELECT id FROM utilisateurs WHERE email = 'client@tianapetals.test' LIMIT 1
);
SET @marouane_id := (
    SELECT id FROM livreurs WHERE nom = 'Marouane' LIMIT 1
);
SET @bouquet_roses_id := (
    SELECT id FROM produits WHERE nom = 'Bouquet de roses' ORDER BY id LIMIT 1
);
SET @tulipes_unite_id := (
    SELECT id FROM produits WHERE nom = 'Tulipes à l’unité' ORDER BY id LIMIT 1
);
SET @composition_id := (
    SELECT id FROM produits WHERE nom = 'Bouquet lys + rose + orchidée' ORDER BY id LIMIT 1
);
SET @tournesols_id := (
    SELECT id FROM produits WHERE nom = 'Tournesols à l’unité' ORDER BY id LIMIT 1
);

INSERT INTO commandes
    (`reference`, utilisateur_id, livreur_id, adresse_livraison, paiement_mode,
     paiement_reference, montant_total, statut)
VALUES
    (
        'TP-DEMO-2026-001',
        @client_demo_id,
        @marouane_id,
        'Lot II M 24, Antananarivo (adresse de démonstration)',
        'mobile_money',
        'DEMO-MM-001',
        82.99,
        'en cours'
    ),
    (
        'TP-DEMO-2026-002',
        @client_demo_id,
        NULL,
        'Lot II M 24, Antananarivo (adresse de démonstration)',
        'cash',
        NULL,
        43.45,
        'en attente'
    )
ON DUPLICATE KEY UPDATE
    utilisateur_id = VALUES(utilisateur_id),
    livreur_id = VALUES(livreur_id),
    adresse_livraison = VALUES(adresse_livraison),
    paiement_mode = VALUES(paiement_mode),
    paiement_reference = VALUES(paiement_reference),
    montant_total = VALUES(montant_total),
    statut = VALUES(statut);

DELETE articles
FROM commande_articles AS articles
INNER JOIN commandes AS commandes_demo ON commandes_demo.id = articles.commande_id
WHERE commandes_demo.`reference` IN ('TP-DEMO-2026-001', 'TP-DEMO-2026-002');

INSERT INTO commande_articles
    (commande_id, produit_id, nom_produit, prix_unitaire, quantite)
SELECT commandes_demo.id, @bouquet_roses_id, 'Bouquet de roses', 39.92, 2
FROM commandes AS commandes_demo
WHERE commandes_demo.`reference` = 'TP-DEMO-2026-001'
UNION ALL
SELECT commandes_demo.id, @tulipes_unite_id, 'Tulipes à l’unité', 3.15, 1
FROM commandes AS commandes_demo
WHERE commandes_demo.`reference` = 'TP-DEMO-2026-001'
UNION ALL
SELECT commandes_demo.id, @composition_id, 'Bouquet lys + rose + orchidée', 32.45, 1
FROM commandes AS commandes_demo
WHERE commandes_demo.`reference` = 'TP-DEMO-2026-002'
UNION ALL
SELECT commandes_demo.id, @tournesols_id, 'Tournesols à l’unité', 5.50, 2
FROM commandes AS commandes_demo
WHERE commandes_demo.`reference` = 'TP-DEMO-2026-002';
