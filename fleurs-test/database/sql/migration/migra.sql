PRAGMA foreign_keys = ON;

-- Migration pour une base EXISTANTE (à exécuter une seule fois).
-- Pour une nouvelle base, schema.sql contient déjà tout cela.


-- ---------- ACTION SUR PRODUIT ----------
CREATE TABLE IF NOT EXISTS action_produit (
    id_action  INTEGER PRIMARY KEY AUTOINCREMENT,
    code       TEXT NOT NULL UNIQUE,
    libelle    TEXT NOT NULL
);

INSERT OR IGNORE INTO action_produit (id_action, code, libelle) VALUES
    (1, 'CREATION',     'Création'),
    (2, 'MODIFICATION', 'Modification'),
    (3, 'DESACTIVATION','Désactivation (suppression logique)'),
    (4, 'REACTIVATION', 'Réactivation'),
    (5, 'SUPPRESSION_DEFINITIVE', 'Suppression définitive');

-- ---------- HISTORIQUE PRODUIT ----------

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
