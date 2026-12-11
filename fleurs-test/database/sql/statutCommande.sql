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


    -- ---------- HISTORIQUE DES STATUTS DE COMMANDE ----------
-- Une ligne à la création de la commande, puis à chaque changement de statut.
-- id_utilisateur = celui qui a fait le changement (NULL si fait par le système).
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

-- Initialise l'historique des commandes existantes une seule fois.
INSERT INTO historique_statut_commande (id_commande, id_statut, date_changement)
SELECT c.id_commande, c.id_statut, c.date_creation
FROM commande AS c
WHERE NOT EXISTS (
    SELECT 1
    FROM historique_statut_commande AS h
    WHERE h.id_commande = c.id_commande
);


-- vue pour statut

SELECT c.reference, s.code, s.libelle, u.email, h.date_changement
FROM historique_statut_commande AS h
JOIN commande AS c ON c.id_commande = h.id_commande
JOIN statut_commande AS s ON s.id_statut = h.id_statut
LEFT JOIN utilisateur AS u ON u.id_utilisateur = h.id_utilisateur
WHERE c.reference = 'REMPLACE_PAR_LA_REFERENCE'
ORDER BY h.id_historique;