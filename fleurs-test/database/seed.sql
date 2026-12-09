PRAGMA foreign_keys = ON;

INSERT OR IGNORE INTO utilisateurs
    (nom, email, telephone, adresse_livraison, mot_de_passe, role)
VALUES
    (
        'Administration Fleur',
        'admin@fleur.test',
        '',
        '',
        '$2y$10$6QDcNdpa/K4RWTQauhPojOEmf4Oi8p24nJENz8tEw72B7tz0MzF8q',
        'admin'
    ),
    (
        'Client Démonstration',
        'client@fleur.test',
        '+261 34 00 000 02',
        'Adresse de démonstration, Antananarivo',
        '$2y$10$6QDcNdpa/K4RWTQauhPojOEmf4Oi8p24nJENz8tEw72B7tz0MzF8q',
        'client'
    );

INSERT INTO produits
    (categorie_id, nom, prix, promo, stock, description)
SELECT id, 'Bouquet de roses', 49.90, 20, 18, 'Bouquet de roses préparé avec soin.'
FROM categories WHERE code = 'bouquet'
AND NOT EXISTS (SELECT 1 FROM produits WHERE nom = 'Bouquet de roses' AND deleted_at IS NULL);

INSERT INTO produits
    (categorie_id, nom, prix, promo, stock, description)
SELECT id, 'Tournesols à l’unité', 5.50, 0, 40, 'Tournesol vendu à l’unité.'
FROM categories WHERE code = 'fleur'
AND NOT EXISTS (SELECT 1 FROM produits WHERE nom = 'Tournesols à l’unité' AND deleted_at IS NULL);
