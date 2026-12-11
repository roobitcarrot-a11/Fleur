PRAGMA foreign_keys = ON;

-- ---------- ROLE ----------
CREATE TABLE IF NOT EXISTS role (
    id_role  INTEGER PRIMARY KEY AUTOINCREMENT,
    code     TEXT NOT NULL UNIQUE,
    libelle  TEXT NOT NULL
);

INSERT OR IGNORE INTO role (id_role, code, libelle) VALUES
    (1, 'CLIENT',       'Client'),
    (2, 'UTILISATEUR',  'Utilisateur'),
    (3, 'GESTIONNAIRE', 'Gestionnaire'),
    (4, 'ADMIN',        'Administrateur');

-- ---------- UTILISATEUR ----------
CREATE TABLE IF NOT EXISTS utilisateur (
    id_utilisateur     INTEGER PRIMARY KEY AUTOINCREMENT,
    id_role            INTEGER NOT NULL DEFAULT 1 REFERENCES role (id_role),
    nom                TEXT NOT NULL,
    email              TEXT NOT NULL UNIQUE,
    email_verified_at  TEXT,                    -- NULL tant que l’adresse n’est pas vérifiée
    telephone          TEXT NOT NULL,
    adresse_livraison  TEXT NOT NULL,
    mot_de_passe       TEXT NOT NULL,      -- hash (bcrypt/argon2), jamais en clair
    date_creation      TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_modification  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_utilisateur_role ON utilisateur (id_role);

-- ---------- PREFERENCES UTILISATEUR ----------
CREATE TABLE IF NOT EXISTS preference_utilisateur (
    id_utilisateur INTEGER PRIMARY KEY
        REFERENCES utilisateur (id_utilisateur) ON DELETE CASCADE ON UPDATE CASCADE,
    langue TEXT NOT NULL DEFAULT 'fr' CHECK (langue IN ('fr', 'en')),
    notifications_active INTEGER NOT NULL DEFAULT 1 CHECK (notifications_active IN (0, 1)),
    date_modification TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ---------- JETONS DE VÉRIFICATION DES ADRESSES E-MAIL ----------
CREATE TABLE IF NOT EXISTS verification_email (
    id_verification INTEGER PRIMARY KEY AUTOINCREMENT,
    id_utilisateur  INTEGER NOT NULL
        REFERENCES utilisateur (id_utilisateur) ON DELETE CASCADE ON UPDATE CASCADE,
    empreinte_jeton TEXT NOT NULL UNIQUE,
    date_expiration TEXT NOT NULL,
    date_utilisation TEXT,
    date_creation   TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_verification_email_user_date
    ON verification_email (id_utilisateur, date_creation);

-- ---------- DEMANDES DE CHANGEMENT D’ADRESSE E-MAIL ----------
CREATE TABLE IF NOT EXISTS changement_email (
    id_changement INTEGER PRIMARY KEY AUTOINCREMENT,
    id_utilisateur INTEGER NOT NULL
        REFERENCES utilisateur (id_utilisateur) ON DELETE CASCADE ON UPDATE CASCADE,
    nouvelle_adresse TEXT NOT NULL,
    empreinte_jeton TEXT NOT NULL UNIQUE,
    date_expiration TEXT NOT NULL,
    date_utilisation TEXT,
    date_creation TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_changement_email_user_date
    ON changement_email (id_utilisateur, date_creation);

-- ---------- CLIENT ----------
CREATE TABLE IF NOT EXISTS client (
    id_client       INTEGER PRIMARY KEY AUTOINCREMENT,
    id_utilisateur  INTEGER NOT NULL UNIQUE
        REFERENCES utilisateur (id_utilisateur) ON DELETE CASCADE ON UPDATE CASCADE,
    date_creation   TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ---------- CATEGORIE ----------
CREATE TABLE IF NOT EXISTS categorie (
    id_categorie   INTEGER PRIMARY KEY AUTOINCREMENT,
    code           TEXT NOT NULL UNIQUE,
    libelle        TEXT NOT NULL UNIQUE,
    date_creation  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

INSERT OR IGNORE INTO categorie (id_categorie, code, libelle) VALUES
    (1, 'BOUQUET', 'Bouquet'),
    (2, 'FLEUR',   'Fleur à l’unité');

-- ---------- PRODUIT ----------
CREATE TABLE IF NOT EXISTS produit (
    id_produit         INTEGER PRIMARY KEY AUTOINCREMENT,
    id_categorie       INTEGER NOT NULL
        REFERENCES categorie (id_categorie) ON DELETE RESTRICT ON UPDATE CASCADE,
    nom                TEXT NOT NULL,
    prix               NUMERIC NOT NULL,
    promo              INTEGER NOT NULL DEFAULT 0,     -- pourcentage de réduction
    stock              INTEGER NOT NULL DEFAULT 0,
    image_path         TEXT,
    description        TEXT,
    actif              INTEGER NOT NULL DEFAULT 1,     -- 1 = actif, 0 = inactif
    deleted_at         TEXT,                            -- NULL = visible ; sinon date de retrait
    date_creation      TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_modification  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_produit_categorie ON produit (id_categorie);
CREATE INDEX IF NOT EXISTS idx_produit_promo ON produit (promo);

-- ---------- HISTORIQUE DES ACTIONS SUR LES PRODUITS ----------
CREATE TABLE IF NOT EXISTS action_produit (
    id_action  INTEGER PRIMARY KEY AUTOINCREMENT,
    code       TEXT NOT NULL UNIQUE,
    libelle    TEXT NOT NULL
);

INSERT OR IGNORE INTO action_produit (id_action, code, libelle) VALUES
    (1, 'CREATION',      'Création'),
    (2, 'MODIFICATION',  'Modification'),
    (3, 'DESACTIVATION', 'Désactivation (suppression logique)'),
    (4, 'REACTIVATION',  'Réactivation'),
    (5, 'SUPPRESSION_DEFINITIVE', 'Suppression définitive');

CREATE TABLE IF NOT EXISTS historique_produit (
    id_historique   INTEGER PRIMARY KEY AUTOINCREMENT,
    id_produit      INTEGER
        REFERENCES produit (id_produit) ON DELETE SET NULL ON UPDATE CASCADE,
    id_action       INTEGER NOT NULL REFERENCES action_produit (id_action),
    id_utilisateur  INTEGER
        REFERENCES utilisateur (id_utilisateur) ON DELETE SET NULL ON UPDATE CASCADE,
    nom             TEXT NOT NULL,
    prix            NUMERIC NOT NULL,
    promo           INTEGER NOT NULL DEFAULT 0,
    stock           INTEGER NOT NULL DEFAULT 0,
    date_action     TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_historique_produit_produit ON historique_produit (id_produit);
CREATE INDEX IF NOT EXISTS idx_historique_produit_action ON historique_produit (id_action);
CREATE INDEX IF NOT EXISTS idx_historique_produit_utilisateur ON historique_produit (id_utilisateur);
CREATE INDEX IF NOT EXISTS idx_historique_produit_date ON historique_produit (date_action);

-- ---------- LIVREUR ----------
CREATE TABLE IF NOT EXISTS livreur (
    id_livreur     INTEGER PRIMARY KEY AUTOINCREMENT,
    nom            TEXT NOT NULL UNIQUE,
    actif          INTEGER NOT NULL DEFAULT 1,
    date_creation  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

-- ---------- MODE DE PAIEMENT ----------
CREATE TABLE IF NOT EXISTS mode_paiement (
    id_mode_paiement  INTEGER PRIMARY KEY AUTOINCREMENT,
    code              TEXT NOT NULL UNIQUE,
    libelle           TEXT NOT NULL
);

INSERT OR IGNORE INTO mode_paiement (id_mode_paiement, code, libelle) VALUES
    (1, 'MOBILE_MONEY', 'Mobile money'),
    (2, 'CASH',         'Paiement à la livraison');

-- ---------- STATUT DE COMMANDE ----------
CREATE TABLE IF NOT EXISTS statut_commande (
    id_statut  INTEGER PRIMARY KEY AUTOINCREMENT,
    code       TEXT NOT NULL UNIQUE,
    libelle    TEXT NOT NULL
);

INSERT OR IGNORE INTO statut_commande (id_statut, code, libelle) VALUES
    (1, 'EN_ATTENTE', 'En attente'),
    (2, 'EN_COURS',   'En cours'),
    (3, 'LIVRE',      'Livré'),
    (4, 'ANNULE',     'Annulé');

-- ---------- COMMANDE ----------
CREATE TABLE IF NOT EXISTS commande (
    id_commande         INTEGER PRIMARY KEY AUTOINCREMENT,
    id_client           INTEGER NOT NULL
        REFERENCES client (id_client) ON DELETE RESTRICT ON UPDATE CASCADE,
    id_livreur          INTEGER
        REFERENCES livreur (id_livreur) ON DELETE SET NULL ON UPDATE CASCADE,
    id_mode_paiement    INTEGER NOT NULL REFERENCES mode_paiement (id_mode_paiement),
    id_statut           INTEGER NOT NULL DEFAULT 1 REFERENCES statut_commande (id_statut),
    reference           TEXT NOT NULL UNIQUE,
    adresse_livraison   TEXT NOT NULL,
    paiement_reference  TEXT,
    montant_total       NUMERIC NOT NULL,
    date_creation       TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_modification   TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_commande_client ON commande (id_client);
CREATE INDEX IF NOT EXISTS idx_commande_livreur ON commande (id_livreur);
CREATE INDEX IF NOT EXISTS idx_commande_statut ON commande (id_statut);
CREATE INDEX IF NOT EXISTS idx_commande_date_creation ON commande (date_creation);

-- ---------- HISTORIQUE DES STATUTS DE COMMANDE ----------
CREATE TABLE IF NOT EXISTS historique_statut_commande (
    id_historique    INTEGER PRIMARY KEY AUTOINCREMENT,
    id_commande      INTEGER NOT NULL
        REFERENCES commande (id_commande) ON DELETE CASCADE ON UPDATE CASCADE,
    id_statut        INTEGER NOT NULL
        REFERENCES statut_commande (id_statut),
    id_utilisateur   INTEGER
        REFERENCES utilisateur (id_utilisateur) ON DELETE SET NULL ON UPDATE CASCADE,
    date_changement  TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_historique_commande ON historique_statut_commande (id_commande);
CREATE INDEX IF NOT EXISTS idx_historique_statut ON historique_statut_commande (id_statut);
CREATE INDEX IF NOT EXISTS idx_historique_utilisateur ON historique_statut_commande (id_utilisateur);

INSERT INTO historique_statut_commande (id_commande, id_statut, date_changement)
SELECT c.id_commande, c.id_statut, c.date_creation
FROM commande AS c
WHERE NOT EXISTS (
    SELECT 1 FROM historique_statut_commande AS h WHERE h.id_commande = c.id_commande
);

-- ---------- ARTICLE DE COMMANDE ----------
-- nom_produit et prix_unitaire sont copiés au moment de la commande (historique)
CREATE TABLE IF NOT EXISTS commande_article (
    id_commande_article  INTEGER PRIMARY KEY AUTOINCREMENT,
    id_commande          INTEGER NOT NULL
        REFERENCES commande (id_commande) ON DELETE CASCADE ON UPDATE CASCADE,
    id_produit           INTEGER
        REFERENCES produit (id_produit) ON DELETE SET NULL ON UPDATE CASCADE,
    nom_produit          TEXT NOT NULL,
    prix_unitaire        NUMERIC NOT NULL,
    quantite             INTEGER NOT NULL DEFAULT 1
);

CREATE INDEX IF NOT EXISTS idx_commande_article_commande ON commande_article (id_commande);
CREATE INDEX IF NOT EXISTS idx_commande_article_produit ON commande_article (id_produit);


-- ---------- JETONS DE RÉINITIALISATION DU MOT DE PASSE ----------
CREATE TABLE IF NOT EXISTS reinitialisation_mot_de_passe (
    id_reinitialisation INTEGER PRIMARY KEY AUTOINCREMENT,
    id_utilisateur      INTEGER NOT NULL
        REFERENCES utilisateur (id_utilisateur) ON DELETE CASCADE ON UPDATE CASCADE,
    empreinte_jeton     TEXT NOT NULL UNIQUE,
    date_expiration     TEXT NOT NULL,
    date_utilisation    TEXT,
    date_creation       TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_reinitialisation_utilisateur
    ON reinitialisation_mot_de_passe (id_utilisateur, date_creation);
