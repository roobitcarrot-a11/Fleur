-- Stocke les nouvelles adresses en attente sans modifier l’adresse actuelle.
-- Exécuter une seule fois sur une base existante.
BEGIN IMMEDIATE;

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

COMMIT;
