-- Ajoute l’horodatage de vérification de l’adresse e-mail.
-- Les comptes existants restent non vérifiés (NULL) jusqu’à leur vérification.
BEGIN IMMEDIATE;

ALTER TABLE utilisateur ADD COLUMN email_verified_at TEXT;

COMMIT;
