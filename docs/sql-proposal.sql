-- ============================================================================
-- PROPOSAL SQL — OPSI A
-- Satu database: db_user
-- Schema aplikasi aset: assets
-- Schema aplikasi user: public
--
-- STATUS: BELUM DIJALANKAN. Dokumen ini hanya proposal untuk direview DBA.
-- Target : PostgreSQL 17, database db_user.
-- Prasyarat:
--   1. Backup db_asset dan db_user sudah dibuat (P0-01).
--   2. Tabel bisnis aset sudah dipindahkan ke schema assets:
--      fixed_assets, locations, asset_statuses, asset_conditions, vendors,
--      brands, asset_types, import_batches, import_logs, print_formats,
--      roles, permissions, role_permission.
--   3. Aplikasi assets_rs memakai search_path: assets,public.
--   4. Tidak ada import batch berstatus processing/validating.
--
-- Catatan:
--   - Semua DDL di bawah ini idempoten sedapat mungkin.
--   - Jangan mengubah public.users/public.units dari aplikasi assets_rs.
--   - Untuk produksi, implementasi tetap disarankan melalui Laravel migration
--     agar tercatat di assets.migrations. File ini menjadi referensi DDL.
-- ============================================================================

BEGIN;

-- ----------------------------------------------------------------------------
-- 0. Schema dan pengecekan prasyarat
-- ----------------------------------------------------------------------------
CREATE SCHEMA IF NOT EXISTS assets;

DO $$
BEGIN
    IF to_regclass('public.users') IS NULL THEN
        RAISE EXCEPTION 'public.users tidak ditemukan. Pastikan database db_user benar.';
    END IF;

    IF to_regclass('public.units') IS NULL THEN
        RAISE EXCEPTION 'public.units tidak ditemukan. Pastikan database db_user benar.';
    END IF;

    IF to_regclass('assets.fixed_assets') IS NULL THEN
        RAISE EXCEPTION 'assets.fixed_assets tidak ditemukan. Pindahkan tabel aset ke schema assets terlebih dahulu.';
    END IF;

    IF to_regclass('assets.roles') IS NULL OR to_regclass('assets.permissions') IS NULL THEN
        RAISE EXCEPTION 'assets.roles/assets.permissions tidak ditemukan. Pindahkan RBAC aset terlebih dahulu.';
    END IF;

    IF to_regclass('assets.role_permission') IS NULL THEN
        RAISE EXCEPTION 'assets.role_permission tidak ditemukan. Pindahkan RBAC aset terlebih dahulu.';
    END IF;
END
$$;

-- ----------------------------------------------------------------------------
-- 1. Role aset per user (pivot multi-role)
--    user_id  -> public.users   (dikelola sistem-user)
--    role_id  -> assets.roles   (dikelola assets_rs)
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS assets.user_roles (
    user_id     bigint NOT NULL REFERENCES public.users(id) ON DELETE CASCADE,
    role_id     bigint NOT NULL REFERENCES assets.roles(id) ON DELETE CASCADE,
    created_at  timestamp(0) without time zone,
    updated_at  timestamp(0) without time zone,
    PRIMARY KEY (user_id, role_id)
);

CREATE INDEX IF NOT EXISTS user_roles_role_id_index
    ON assets.user_roles (role_id);

COMMENT ON TABLE assets.user_roles IS
    'Role RBAC aset per user shared. User berasal dari public.users (sistem-user).';

-- ----------------------------------------------------------------------------
-- 2. Alias PIC lama -> user
--    Menyimpan 93 nilai PIC legacy dan hasil review manual.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS assets.pic_aliases (
    id                bigserial PRIMARY KEY,
    alias             varchar(255) NOT NULL UNIQUE,
    normalized_alias  varchar(255) NOT NULL UNIQUE,
    user_id           bigint REFERENCES public.users(id) ON DELETE SET NULL,
    status            varchar(20) NOT NULL DEFAULT 'pending',
    confidence        numeric(5,4),
    notes             text,
    verified_by       bigint REFERENCES public.users(id) ON DELETE SET NULL,
    verified_at       timestamp(0) without time zone,
    created_at        timestamp(0) without time zone,
    updated_at        timestamp(0) without time zone,
    CONSTRAINT pic_aliases_status_check
        CHECK (status IN ('pending', 'mapped', 'ignored')),
    CONSTRAINT pic_aliases_confidence_check
        CHECK (confidence IS NULL OR (confidence >= 0 AND confidence <= 1)),
    CONSTRAINT pic_aliases_mapped_requires_user
        CHECK (status <> 'mapped' OR user_id IS NOT NULL)
);

CREATE INDEX IF NOT EXISTS pic_aliases_status_index
    ON assets.pic_aliases (status);
CREATE INDEX IF NOT EXISTS pic_aliases_user_id_index
    ON assets.pic_aliases (user_id);

COMMENT ON TABLE assets.pic_aliases IS
    'Mapping teks PIC legacy ke public.users; nilai asli tetap disimpan di fixed_assets.pic.';
COMMENT ON COLUMN assets.pic_aliases.normalized_alias IS
    'Hasil normalisasi: lowercase, hapus gelar setelah koma, hapus title, rapikan spasi.';

-- ----------------------------------------------------------------------------
-- 3. Nomor dokumen serah terima
--    Format: BAST/YYYY/0001 (fungsi opsional; service boleh generate sendiri)
-- ----------------------------------------------------------------------------
CREATE SEQUENCE IF NOT EXISTS assets.asset_handover_number_seq START WITH 1;

CREATE OR REPLACE FUNCTION assets.next_handover_number(p_prefix text DEFAULT 'BAST')
RETURNS text
LANGUAGE sql
VOLATILE
AS $$
    SELECT p_prefix || '/' || to_char(CURRENT_DATE, 'YYYY') || '/' ||
           lpad(nextval('assets.asset_handover_number_seq')::text, 4, '0');
$$;

COMMENT ON FUNCTION assets.next_handover_number(text) IS
    'Generate nomor dokumen serah terima, contoh BAST/2026/0001.';

-- ----------------------------------------------------------------------------
-- 4. Riwayat serah terima aset
--    Menyimpan snapshot PIC/unit lama dan baru agar tetap terbaca
--    walaupun user/unit dihapus di kemudian hari.
-- ----------------------------------------------------------------------------
CREATE TABLE IF NOT EXISTS assets.asset_handovers (
    id                bigserial PRIMARY KEY,
    fixed_asset_id    bigint NOT NULL REFERENCES assets.fixed_assets(id) ON DELETE RESTRICT,
    document_number   varchar(100) NOT NULL UNIQUE,
    handover_date     date NOT NULL DEFAULT CURRENT_DATE,

    from_user_id      bigint REFERENCES public.users(id) ON DELETE SET NULL,
    from_pic_name     varchar(255),
    from_unit_id      bigint REFERENCES public.units(id) ON DELETE SET NULL,

    to_user_id        bigint REFERENCES public.users(id) ON DELETE SET NULL,
    to_pic_name       varchar(255) NOT NULL,
    to_unit_id        bigint REFERENCES public.units(id) ON DELETE SET NULL,

    location_id       bigint REFERENCES assets.locations(id) ON DELETE SET NULL,
    condition_id      bigint REFERENCES assets.asset_conditions(id) ON DELETE SET NULL,
    status_id         bigint REFERENCES assets.asset_statuses(id) ON DELETE SET NULL,

    notes             text,
    attachment_path   varchar(500),
    status            varchar(20) NOT NULL DEFAULT 'completed',
    created_by        bigint REFERENCES public.users(id) ON DELETE SET NULL,
    updated_by        bigint REFERENCES public.users(id) ON DELETE SET NULL,
    created_at        timestamp(0) without time zone,
    updated_at        timestamp(0) without time zone,
    deleted_at        timestamp(0) without time zone,

    CONSTRAINT asset_handovers_status_check
        CHECK (status IN ('draft', 'completed', 'cancelled')),
    CONSTRAINT asset_handovers_to_pic_not_empty
        CHECK (btrim(to_pic_name) <> '')
);

CREATE INDEX IF NOT EXISTS asset_handovers_fixed_asset_date_index
    ON assets.asset_handovers (fixed_asset_id, handover_date DESC);
CREATE INDEX IF NOT EXISTS asset_handovers_handover_date_index
    ON assets.asset_handovers (handover_date DESC);
CREATE INDEX IF NOT EXISTS asset_handovers_from_user_id_index
    ON assets.asset_handovers (from_user_id);
CREATE INDEX IF NOT EXISTS asset_handovers_to_user_id_index
    ON assets.asset_handovers (to_user_id);
CREATE INDEX IF NOT EXISTS asset_handovers_status_index
    ON assets.asset_handovers (status);

COMMENT ON TABLE assets.asset_handovers IS
    'Riwayat serah terima aset: snapshot PIC/unit lama dan baru, nomor dokumen, dan audit.';
COMMENT ON COLUMN assets.asset_handovers.from_pic_name IS
    'Snapshot nama PIC lama saat serah terima; tetap ada jika user dihapus.';
COMMENT ON COLUMN assets.asset_handovers.to_pic_name IS
    'Snapshot nama PIC baru saat serah terima; wajib terisi.';

-- ----------------------------------------------------------------------------
-- 5. PIC pada fixed_assets
--    pic_user_id -> public.users; pic (teks) tetap dipertahankan sebagai
--    fallback legacy dan snapshot nama.
-- ----------------------------------------------------------------------------
ALTER TABLE assets.fixed_assets
    ADD COLUMN IF NOT EXISTS pic_user_id bigint;

DO $$
BEGIN
    IF NOT EXISTS (
        SELECT 1
        FROM pg_constraint
        WHERE conname = 'fixed_assets_pic_user_id_foreign'
          AND conrelid = 'assets.fixed_assets'::regclass
    ) THEN
        ALTER TABLE assets.fixed_assets
            ADD CONSTRAINT fixed_assets_pic_user_id_foreign
            FOREIGN KEY (pic_user_id) REFERENCES public.users(id) ON DELETE SET NULL;
    END IF;
END
$$;

CREATE INDEX IF NOT EXISTS fixed_assets_pic_user_id_index
    ON assets.fixed_assets (pic_user_id);

COMMENT ON COLUMN assets.fixed_assets.pic_user_id IS
    'FK ke public.users.id. NULL berarti PIC belum terhubung atau aset tanpa PIC.';
COMMENT ON COLUMN assets.fixed_assets.pic IS
    'Teks PIC legacy/fallback. Dipertahankan untuk audit dan aset yang belum termapping.';

-- ----------------------------------------------------------------------------
-- 6. Permission dan menu baru
--    Sesuaikan "group" dengan konvensi MenuPermissionSeeder yang ada.
-- ----------------------------------------------------------------------------
INSERT INTO assets.permissions (name, display_name, description, "group", created_at, updated_at)
VALUES
    ('menu_handovers',     'Menu Serah Terima',   'Akses menu serah terima aset',              'menu',     now(), now()),
    ('view_handovers',     'Lihat Serah Terima',  'Melihat riwayat serah terima aset',         'handover', now(), now()),
    ('manage_handovers',   'Kelola Serah Terima', 'Membuat dan mengubah serah terima aset',    'handover', now(), now()),
    ('menu_pic_mapping',   'Menu Mapping PIC',    'Akses menu review mapping PIC',             'menu',     now(), now()),
    ('manage_pic_mapping', 'Kelola Mapping PIC',  'Review dan terapkan mapping PIC ke user',   'pic',      now(), now())
ON CONFLICT (name) DO NOTHING;

-- Berikan semua permission baru ke role admin aset.
INSERT INTO assets.role_permission (role_id, permission_id, created_at, updated_at)
SELECT r.id, p.id, now(), now()
FROM assets.roles r
CROSS JOIN assets.permissions p
WHERE r.name = 'admin'
  AND p.name IN (
      'menu_handovers',
      'view_handovers',
      'manage_handovers',
      'menu_pic_mapping',
      'manage_pic_mapping'
  )
ON CONFLICT (role_id, permission_id) DO NOTHING;

-- ----------------------------------------------------------------------------
-- 7. Mapping role admin lama
--    User admin di public.users diberi role admin aset.
--    Ubah username jika admin sistem-user bukan "admin".
-- ----------------------------------------------------------------------------
INSERT INTO assets.user_roles (user_id, role_id, created_at, updated_at)
SELECT u.id, r.id, now(), now()
FROM public.users u
CROSS JOIN assets.roles r
WHERE u.username = 'admin'
  AND r.name = 'admin'
ON CONFLICT (user_id, role_id) DO NOTHING;

-- ----------------------------------------------------------------------------
-- 8. Backfill PIC dari alias yang sudah berstatus mapped
--    Jalankan setelah review mapping (P3-07/P3-08) selesai.
--    Aman dijalankan berulang: hanya mengisi baris yang masih NULL.
-- ----------------------------------------------------------------------------
-- UPDATE assets.fixed_assets fa
-- SET pic_user_id = pa.user_id,
--     updated_at = now()
-- FROM assets.pic_aliases pa
-- WHERE pa.status = 'mapped'
--   AND pa.user_id IS NOT NULL
--   AND btrim(fa.pic) = pa.alias
--   AND fa.pic_user_id IS NULL;

-- ----------------------------------------------------------------------------
-- 9. Verifikasi (jalankan manual setelah DDL/backfill)
-- ----------------------------------------------------------------------------
-- 9.1 Row count user/unit/aset
-- SELECT 'users' AS item, count(*) FROM public.users
-- UNION ALL SELECT 'units', count(*) FROM public.units
-- UNION ALL SELECT 'fixed_assets', count(*) FROM assets.fixed_assets
-- UNION ALL SELECT 'import_logs', count(*) FROM assets.import_logs;
--
-- 9.2 Pastikan tidak ada PIC user yatim
-- SELECT count(*) AS orphan_pic_user
-- FROM assets.fixed_assets fa
-- LEFT JOIN public.users u ON u.id = fa.pic_user_id
-- WHERE fa.pic_user_id IS NOT NULL AND u.id IS NULL;
--
-- 9.3 Pastikan tidak ada handover yatim
-- SELECT count(*) AS orphan_handover
-- FROM assets.asset_handovers h
-- LEFT JOIN assets.fixed_assets fa ON fa.id = h.fixed_asset_id
-- LEFT JOIN public.users fu ON fu.id = h.from_user_id
-- LEFT JOIN public.users tu ON tu.id = h.to_user_id
-- WHERE fa.id IS NULL
--    OR (h.from_user_id IS NOT NULL AND fu.id IS NULL)
--    OR (h.to_user_id IS NOT NULL AND tu.id IS NULL);
--
-- 9.4 Progres mapping
-- SELECT status, count(*) FROM assets.pic_aliases GROUP BY status ORDER BY status;
-- SELECT
--     count(*) FILTER (WHERE pic_user_id IS NOT NULL) AS pic_terhubung,
--     count(*) FILTER (WHERE pic IS NOT NULL AND btrim(pic) <> '') AS punya_pic_teks,
--     count(*) FILTER (WHERE pic_user_id IS NULL AND pic IS NOT NULL AND btrim(pic) <> '') AS belum_terhubung
-- FROM assets.fixed_assets;
--
-- 9.5 Cek permission admin
-- SELECT p.name
-- FROM assets.roles r
-- JOIN assets.role_permission rp ON rp.role_id = r.id
-- JOIN assets.permissions p ON p.id = rp.permission_id
-- WHERE r.name = 'admin'
--   AND p.name IN ('menu_handovers','view_handovers','manage_handovers','menu_pic_mapping','manage_pic_mapping');

COMMIT;

-- ============================================================================
-- ROLLBACK (HANYA SEBELUM GO-LIVE / BELUM ADA DATA HANDOVER)
-- Jangan jalankan jika asset_handovers sudah berisi data produksi.
-- ============================================================================
-- BEGIN;
-- DROP TABLE IF EXISTS assets.asset_handovers;
-- DROP FUNCTION IF EXISTS assets.next_handover_number(text);
-- DROP SEQUENCE IF EXISTS assets.asset_handover_number_seq;
-- DROP TABLE IF EXISTS assets.pic_aliases;
-- DROP TABLE IF EXISTS assets.user_roles;
-- ALTER TABLE assets.fixed_assets
--     DROP CONSTRAINT IF EXISTS fixed_assets_pic_user_id_foreign;
-- DROP INDEX IF EXISTS assets.fixed_assets_pic_user_id_index;
-- ALTER TABLE assets.fixed_assets DROP COLUMN IF EXISTS pic_user_id;
-- DELETE FROM assets.permissions
-- WHERE name IN (
--     'menu_handovers','view_handovers','manage_handovers',
--     'menu_pic_mapping','manage_pic_mapping'
-- );
-- COMMIT;

-- ============================================================================
-- CATATAN OPERASIONAL
-- ============================================================================
-- 1. Setelah DDL, aplikasi assets_rs harus memakai:
--      DB_DATABASE=db_user
--      DB_SEARCH_PATH=assets,public
--      DB_MIGRATION_TABLE=assets.migrations
--      SESSION_TABLE=assets.sessions
--      DB_CACHE_TABLE=assets.cache
--      DB_QUEUE_TABLE=assets.jobs
--      SESSION_COOKIE=assets_rs_session
--      CACHE_PREFIX=assets_rs
-- 2. Jangan menjalankan migration sistem-user yang men-drop roles/permissions
--    pada schema assets. Tabel RBAC aset berada di schema terpisah justru
--    untuk menghindari hal ini.
-- 3. Foreign key fixed_asset_id memakai ON DELETE RESTRICT agar riwayat
--    serah terima tidak hilang. Aset yang sudah punya riwayat tidak boleh
--    dihapus permanen; gunakan arsip/soft delete jika diperlukan.
-- 4. Nomor dokumen harus unik. Jika service memakai fungsi
--    assets.next_handover_number(), panggil di dalam transaksi yang sama
--    dengan insert handover.
-- 5. File ini tidak mengubah data apa pun sampai dijalankan secara sadar
--    oleh DBA/developer setelah backup dan approval.
