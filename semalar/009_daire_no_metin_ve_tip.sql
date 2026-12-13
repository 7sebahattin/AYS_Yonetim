-- ============================================================
-- 009 — Daire numarası serbest metin + daire tipi
--
-- SORUN: daire_no yalnızca sayıydı. Bodrum (-1) daire, dubleks / ters
-- dubleks daire ya da "Z1", "B-1" gibi numaralar girilemiyordu.
--
-- ÇÖZÜM:
--   • daire_no  → VARCHAR(20): 1, 12, -1, Z1, B-1 …
--     Benzersizlik kuralı aynı kalır: uq_site_blok_daire (site_id,
--     blok_id, daire_no). Mevcut sayılar metne olduğu gibi dönüşür
--     ("7" → "7"), hiçbir numara değişmez.
--   • tip       → normal / dubleks / ters_dubleks / dukkan (yalnızca
--     bilgi amaçlı rozet; aidat hesabını etkilemez).
--
-- Her iki ifade de tekrar çalıştırılabilir (idempotent).
-- ============================================================
ALTER TABLE daireler MODIFY COLUMN daire_no VARCHAR(20) CHARACTER SET utf8mb4 COLLATE utf8mb4_turkish_ci NOT NULL;
ALTER TABLE daireler ADD COLUMN IF NOT EXISTS tip ENUM('normal','dubleks','ters_dubleks','dukkan') NOT NULL DEFAULT 'normal' AFTER kat
