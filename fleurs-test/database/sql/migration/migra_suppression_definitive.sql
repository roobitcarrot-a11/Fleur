PRAGMA foreign_keys = ON;

-- À exécuter une seule fois sur les bases où migra.sql avait déjà été appliqué
-- avec historique_produit.id_produit NOT NULL / ON DELETE RESTRICT.
-- La suppression définitive conserve les snapshots d'historique, sans garder
-- une référence vers le produit supprimé.

INSERT OR IGNORE INTO action_produit (code, libelle)
VALUES ('SUPPRESSION_DEFINITIVE', 'Suppression définitive');

CREATE TABLE historique_produit_new (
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

INSERT INTO historique_produit_new
    (id_historique, id_produit, id_action, id_utilisateur, nom, prix, promo, stock, date_action)
SELECT id_historique, id_produit, id_action, id_utilisateur, nom, prix, promo, stock, date_action
FROM historique_produit;

DROP TABLE historique_produit;
ALTER TABLE historique_produit_new RENAME TO historique_produit;

CREATE INDEX IF NOT EXISTS idx_historique_produit_produit ON historique_produit (id_produit);
CREATE INDEX IF NOT EXISTS idx_historique_produit_action ON historique_produit (id_action);
CREATE INDEX IF NOT EXISTS idx_historique_produit_utilisateur ON historique_produit (id_utilisateur);
CREATE INDEX IF NOT EXISTS idx_historique_produit_date ON historique_produit (date_action);
