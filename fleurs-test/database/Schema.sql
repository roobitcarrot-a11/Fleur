PRAGMA foreign_keys = ON;

CREATE TABLE IF NOT EXISTS utilisateurs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nom TEXT NOT NULL,
    email TEXT NOT NULL COLLATE NOCASE UNIQUE,
    telephone TEXT NOT NULL DEFAULT '',
    adresse_livraison TEXT NOT NULL DEFAULT '',
    mot_de_passe TEXT NOT NULL,
    role TEXT NOT NULL DEFAULT 'client'
        CHECK (role IN ('client', 'utilisateur', 'gestionnaire', 'admin')),
    date_creation TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_modification TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_utilisateurs_role ON utilisateurs (role);

CREATE TABLE IF NOT EXISTS categories (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    code TEXT NOT NULL UNIQUE,
    libelle TEXT NOT NULL UNIQUE,
    deleted_at TEXT
);

CREATE TABLE IF NOT EXISTS produits (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    categorie_id INTEGER NOT NULL REFERENCES categories (id) ON DELETE RESTRICT,
    nom TEXT NOT NULL,
    prix NUMERIC NOT NULL CHECK (prix > 0),
    promo INTEGER NOT NULL DEFAULT 0 CHECK (promo BETWEEN 0 AND 90),
    stock INTEGER NOT NULL DEFAULT 0 CHECK (stock >= 0),
    image_path TEXT,
    description TEXT,
    actif INTEGER NOT NULL DEFAULT 1 CHECK (actif IN (0, 1)),
    date_creation TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_modification TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_produits_categorie ON produits (categorie_id);
CREATE INDEX IF NOT EXISTS idx_produits_actifs ON produits (actif, deleted_at);

CREATE TABLE IF NOT EXISTS livreurs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    nom TEXT NOT NULL UNIQUE,
    actif INTEGER NOT NULL DEFAULT 1 CHECK (actif IN (0, 1)),
    date_creation TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at TEXT
);

CREATE TABLE IF NOT EXISTS commandes (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    reference TEXT NOT NULL UNIQUE,
    utilisateur_id INTEGER NOT NULL REFERENCES utilisateurs (id) ON DELETE RESTRICT,
    livreur_id INTEGER REFERENCES livreurs (id) ON DELETE SET NULL,
    adresse_livraison TEXT NOT NULL,
    paiement_mode TEXT NOT NULL CHECK (paiement_mode IN ('mobile_money', 'cash')),
    paiement_reference TEXT,
    montant_total NUMERIC NOT NULL DEFAULT 0 CHECK (montant_total >= 0),
    statut TEXT NOT NULL DEFAULT 'en attente'
        CHECK (statut IN ('en attente', 'en cours', 'livré', 'annulé')),
    date_creation TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    date_modification TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP,
    deleted_at TEXT
);
CREATE INDEX IF NOT EXISTS idx_commandes_utilisateur ON commandes (utilisateur_id);
CREATE INDEX IF NOT EXISTS idx_commandes_statut_date ON commandes (statut, date_creation);

CREATE TABLE IF NOT EXISTS commande_articles (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    commande_id INTEGER NOT NULL REFERENCES commandes (id) ON DELETE CASCADE,
    produit_id INTEGER REFERENCES produits (id) ON DELETE SET NULL,
    nom_produit TEXT NOT NULL,
    prix_unitaire NUMERIC NOT NULL CHECK (prix_unitaire >= 0),
    quantite INTEGER NOT NULL CHECK (quantite > 0)
);
CREATE INDEX IF NOT EXISTS idx_commande_articles_commande ON commande_articles (commande_id);
CREATE INDEX IF NOT EXISTS idx_commande_articles_produit ON commande_articles (produit_id);

INSERT OR IGNORE INTO categories (code, libelle) VALUES
    ('bouquet', 'Bouquet'),
    ('fleur', 'Fleur à l’unité');

INSERT OR IGNORE INTO livreurs (nom) VALUES
    ('Marouane'),
    ('Tsiry'),
    ('Rivelio');

CREATE TABLE IF NOT EXISTS password_resets (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    utilisateur_id INTEGER NOT NULL REFERENCES utilisateurs (id) ON DELETE CASCADE,
    token_hash TEXT NOT NULL UNIQUE,
    expires_at TEXT NOT NULL,
    used_at TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_password_resets_user ON password_resets (utilisateur_id);
CREATE INDEX IF NOT EXISTS idx_password_resets_expires ON password_resets (expires_at);

CREATE TABLE IF NOT EXISTS email_verifications (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    utilisateur_id INTEGER NOT NULL REFERENCES utilisateurs (id) ON DELETE CASCADE,
    target_email TEXT NOT NULL COLLATE NOCASE,
    purpose TEXT NOT NULL CHECK (purpose IN ('register', 'change_email')),
    token_hash TEXT NOT NULL UNIQUE,
    expires_at TEXT NOT NULL,
    verified_at TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_email_verifications_user ON email_verifications (utilisateur_id);

CREATE TABLE IF NOT EXISTS audit_logs (
    id INTEGER PRIMARY KEY AUTOINCREMENT,
    actor_id INTEGER,
    actor_email TEXT,
    actor_role TEXT,
    action TEXT NOT NULL,
    target_type TEXT NOT NULL,
    target_id TEXT,
    details TEXT,
    ip_address TEXT,
    user_agent TEXT,
    created_at TEXT NOT NULL DEFAULT CURRENT_TIMESTAMP
);
CREATE INDEX IF NOT EXISTS idx_audit_logs_created_at ON audit_logs (created_at);
CREATE INDEX IF NOT EXISTS idx_audit_logs_action ON audit_logs (action);
CREATE INDEX IF NOT EXISTS idx_audit_logs_actor ON audit_logs (actor_id);