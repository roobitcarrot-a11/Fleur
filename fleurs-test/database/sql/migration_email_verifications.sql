-- Ajoute le stockage des jetons temporaires de vérification d’adresse.
-- Exécuter une seule fois sur une base existante.
BEGIN IMMEDIATE;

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

COMMIT;
