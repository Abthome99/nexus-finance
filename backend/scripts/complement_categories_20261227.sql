-- =============================================================================
-- Complément du catalogue de catégories — NEXUS Finance
-- Foyer réel : bbf322c9-f2c4-4ec7-87d3-95dca529e4d9 (Maison TOURE)
--
-- Principes appliqués :
--  * AUCUNE suppression, AUCUNE modification d'une ligne existante.
--  * Liste PLATE : parent_id forcé à NULL (aucune sous-catégorie).
--  * Idempotent : INSERT ... WHERE NOT EXISTS — ré-exécution sans doublon.
--  * 13 ajouts uniquement (trouves réels de la liste utilisateur, dédupliqués
--    contre les 81 catégories existantes).
-- =============================================================================

INSERT INTO categories (id, household_id, name, icon, color, parent_id, is_system, created_at, updated_at)
SELECT md5(random()::text || 'complement-cat')::uuid,
       'bbf322c9-f2c4-4ec7-87d3-95dca529e4d9',
       'Charges locatives', '🔑', '#fb923c', NULL, false, now(), now()
WHERE NOT EXISTS (SELECT 1 FROM categories WHERE household_id = 'bbf322c9-f2c4-4ec7-87d3-95dca529e4d9' AND lower(trim(name)) = lower('Charges locatives'));

INSERT INTO categories (id, household_id, name, icon, color, parent_id, is_system, created_at, updated_at)
SELECT md5(random()::text || 'complement-cat')::uuid,
       'bbf322c9-f2c4-4ec7-87d3-95dca529e4d9',
       'Chauffage', '🔥', '#f97316', NULL, false, now(), now()
WHERE NOT EXISTS (SELECT 1 FROM categories WHERE household_id = 'bbf322c9-f2c4-4ec7-87d3-95dca529e4d9' AND lower(trim(name)) = lower('Chauffage'));

INSERT INTO categories (id, household_id, name, icon, color, parent_id, is_system, created_at, updated_at)
SELECT md5(random()::text || 'complement-cat')::uuid,
       'bbf322c9-f2c4-4ec7-87d3-95dca529e4d9',
       'Assurance habitation', '🛡️', '#14b8a6', NULL, false, now(), now()
WHERE NOT EXISTS (SELECT 1 FROM categories WHERE household_id = 'bbf322c9-f2c4-4ec7-87d3-95dca529e4d9' AND lower(trim(name)) = lower('Assurance habitation'));

INSERT INTO categories (id, household_id, name, icon, color, parent_id, is_system, created_at, updated_at)
SELECT md5(random()::text || 'complement-cat')::uuid,
       'bbf322c9-f2c4-4ec7-87d3-95dca529e4d9',
       'Taxe foncière', '🏛️', '#64748b', NULL, false, now(), now()
WHERE NOT EXISTS (SELECT 1 FROM categories WHERE household_id = 'bbf322c9-f2c4-4ec7-87d3-95dca529e4d9' AND lower(trim(name)) = lower('Taxe foncière'));

INSERT INTO categories (id, household_id, name, icon, color, parent_id, is_system, created_at, updated_at)
SELECT md5(random()::text || 'complement-cat')::uuid,
       'bbf322c9-f2c4-4ec7-87d3-95dca529e4d9',
       'Impôt sur le revenu', '🧾', '#64748b', NULL, false, now(), now()
WHERE NOT EXISTS (SELECT 1 FROM categories WHERE household_id = 'bbf322c9-f2c4-4ec7-87d3-95dca529e4d9' AND lower(trim(name)) = lower('Impôt sur le revenu'));

INSERT INTO categories (id, household_id, name, icon, color, parent_id, is_system, created_at, updated_at)
SELECT md5(random()::text || 'complement-cat')::uuid,
       'bbf322c9-f2c4-4ec7-87d3-95dca529e4d9',
       'Assurance auto', '🚗', '#2563eb', NULL, false, now(), now()
WHERE NOT EXISTS (SELECT 1 FROM categories WHERE household_id = 'bbf322c9-f2c4-4ec7-87d3-95dca529e4d9' AND lower(trim(name)) = lower('Assurance auto'));

INSERT INTO categories (id, household_id, name, icon, color, parent_id, is_system, created_at, updated_at)
SELECT md5(random()::text || 'complement-cat')::uuid,
       'bbf322c9-f2c4-4ec7-87d3-95dca529e4d9',
       'Assurance responsabilité civile', '🤝', '#0d9488', NULL, false, now(), now()
WHERE NOT EXISTS (SELECT 1 FROM categories WHERE household_id = 'bbf322c9-f2c4-4ec7-87d3-95dca529e4d9' AND lower(trim(name)) = lower('Assurance responsabilité civile'));

INSERT INTO categories (id, household_id, name, icon, color, parent_id, is_system, created_at, updated_at)
SELECT md5(random()::text || 'complement-cat')::uuid,
       'bbf322c9-f2c4-4ec7-87d3-95dca529e4d9',
       'Cantine enfants', '🍱', '#f472b6', NULL, false, now(), now()
WHERE NOT EXISTS (SELECT 1 FROM categories WHERE household_id = 'bbf322c9-f2c4-4ec7-87d3-95dca529e4d9' AND lower(trim(name)) = lower('Cantine enfants'));

INSERT INTO categories (id, household_id, name, icon, color, parent_id, is_system, created_at, updated_at)
SELECT md5(random()::text || 'complement-cat')::uuid,
       'bbf322c9-f2c4-4ec7-87d3-95dca529e4d9',
       'Pension alimentaire', '👪', '#ec4899', NULL, false, now(), now()
WHERE NOT EXISTS (SELECT 1 FROM categories WHERE household_id = 'bbf322c9-f2c4-4ec7-87d3-95dca529e4d9' AND lower(trim(name)) = lower('Pension alimentaire'));

INSERT INTO categories (id, household_id, name, icon, color, parent_id, is_system, created_at, updated_at)
SELECT md5(random()::text || 'complement-cat')::uuid,
       'bbf322c9-f2c4-4ec7-87d3-95dca529e4d9',
       'Activités extrascolaires', '🎒', '#f472b6', NULL, false, now(), now()
WHERE NOT EXISTS (SELECT 1 FROM categories WHERE household_id = 'bbf322c9-f2c4-4ec7-87d3-95dca529e4d9' AND lower(trim(name)) = lower('Activités extrascolaires'));

INSERT INTO categories (id, household_id, name, icon, color, parent_id, is_system, created_at, updated_at)
SELECT md5(random()::text || 'complement-cat')::uuid,
       'bbf322c9-f2c4-4ec7-87d3-95dca529e4d9',
       'Frais administratifs et juridiques', '📋', '#6366f1', NULL, false, now(), now()
WHERE NOT EXISTS (SELECT 1 FROM categories WHERE household_id = 'bbf322c9-f2c4-4ec7-87d3-95dca529e4d9' AND lower(trim(name)) = lower('Frais administratifs et juridiques'));

INSERT INTO categories (id, household_id, name, icon, color, parent_id, is_system, created_at, updated_at)
SELECT md5(random()::text || 'complement-cat')::uuid,
       'bbf322c9-f2c4-4ec7-87d3-95dca529e4d9',
       'Contrôle technique', '🔧', '#2563eb', NULL, false, now(), now()
WHERE NOT EXISTS (SELECT 1 FROM categories WHERE household_id = 'bbf322c9-f2c4-4ec7-87d3-95dca529e4d9' AND lower(trim(name)) = lower('Contrôle technique'));

INSERT INTO categories (id, household_id, name, icon, color, parent_id, is_system, created_at, updated_at)
SELECT md5(random()::text || 'complement-cat')::uuid,
       'bbf322c9-f2c4-4ec7-87d3-95dca529e4d9',
       'Entretien du jardin', '🌱', '#22c55e', NULL, false, now(), now()
WHERE NOT EXISTS (SELECT 1 FROM categories WHERE household_id = 'bbf322c9-f2c4-4ec7-87d3-95dca529e4d9' AND lower(trim(name)) = lower('Entretien du jardin'));

-- =============================================================================
-- VÉRIFICATIONS (lecture seule)
-- =============================================================================
SELECT 'TOTAL AVAPRES (attendu 94)' AS jauge, count(*) FROM categories WHERE household_id = 'bbf322c9-f2c4-4ec7-87d3-95dca529e4d9';
SELECT 'SOUS-CATEGORIES (doit rester 0)' AS jauge, count(*) FROM categories WHERE household_id = 'bbf322c9-f2c4-4ec7-87d3-95dca529e4d9' AND parent_id IS NOT NULL;
SELECT name, icon FROM categories
WHERE household_id = 'bbf322c9-f2c4-4ec7-87d3-95dca529e4d9'
  AND name IN ('Charges locatives','Chauffage','Assurance habitation','Taxe foncière','Impôt sur le revenu',
               'Assurance auto','Assurance responsabilité civile','Cantine enfants','Pension alimentaire',
               'Activités extrascolaires','Frais administratifs et juridiques','Contrôle technique','Entretien du jardin')
ORDER BY name;