-- ---------- TYPE D'ACTION D'AUDIT ----------
CREATE TABLE IF NOT EXISTS type_audit (
    id_type_audit  INTEGER PRIMARY KEY AUTOINCREMENT,
    code           TEXT NOT NULL UNIQUE,
    libelle        TEXT NOT NULL
);

INSERT OR IGNORE INTO type_audit (id_type_audit, code, libelle) VALUES
    (1, 'CONNEXION_ECHOUEE',      'Connexion échouée'),
    (2, 'SUPPRESSION_LOGIQUE',    'Suppression logique'),
    (3, 'SUPPRESSION_DEFINITIVE', 'Suppression définitive'),
    (4, 'CHANGEMENT_ROLE',        'Changement de rôle');

-- ---------- AUDIT LOG ----------
-- Journal des actions sensibles. Une ligne par événement, jamais modifiée ni supprimée.
-- id_utilisateur = qui a fait l'action (NULL si inconnu : ex. connexion échouée avec un email inexistant).
-- identifiant    = email saisi lors d'une connexion échouée.
-- entite / id_entite = table et ligne concernées (ex. 'produit', 12). Pas de clé étrangère
--                      volontairement : la trace doit survivre à la suppression de la ligne.
-- ancienne_valeur / nouvelle_valeur = texte libre (ex. rôle avant / après).
CREATE TABLE IF NOT EXISTS audit_log (
    id_audit         INTEGER PRIMARY KEY AUTOINCREMENT,
    id_type_audit    INTEGER NOT NULL REFERENCES type_audit (id_type_audit),
    id_utilisateur   INTEGER
        REFERENCES utilisateur (id_utilisateur) ON DELETE SET NULL ON UPDATE CASCADE,
    identifiant      TEXT,
    entite           TEXT,
    id_entite        INTEGER,
    ancienne_valeur  TEXT,
    nouvelle_valeur  TEXT,
    details          TEXT,
    adresse_ip       TEXT,
    user_agent       TEXT,
    date_action      TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);

CREATE INDEX IF NOT EXISTS idx_audit_log_type ON audit_log (id_type_audit);
CREATE INDEX IF NOT EXISTS idx_audit_log_utilisateur ON audit_log (id_utilisateur);
CREATE INDEX IF NOT EXISTS idx_audit_log_entite ON audit_log (entite, id_entite);
CREATE INDEX IF NOT EXISTS idx_audit_log_date ON audit_log (date_action);

-- regarder les logs ()
DROP VIEW IF EXISTS logType;

CREATE VIEW logType AS
SELECT a.id_audit, a.date_action, t.code, a.identifiant, a.entite, a.id_entite, a.details, a.adresse_ip
FROM audit_log a
JOIN type_audit t ON t.id_type_audit = a.id_type_audit;