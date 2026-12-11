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
