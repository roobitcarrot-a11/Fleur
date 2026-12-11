-- Préférences persistantes de langue et de notifications par compte.
BEGIN IMMEDIATE;

CREATE TABLE IF NOT EXISTS preference_utilisateur (
    id_utilisateur INTEGER PRIMARY KEY
        REFERENCES utilisateur (id_utilisateur) ON DELETE CASCADE ON UPDATE CASCADE,
    langue TEXT NOT NULL DEFAULT 'fr' CHECK (langue IN ('fr', 'en')),
    notifications_active INTEGER NOT NULL DEFAULT 1 CHECK (notifications_active IN (0, 1)),
    date_modification TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

COMMIT;
