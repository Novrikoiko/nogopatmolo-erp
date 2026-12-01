-- =====================================================================
-- 01_auth.sql — Tabel login aplikasi (bukan bagian skema Fase 3)
-- Jalankan sekali: psql -U postgres -d nogopatmolo_data -f sql/01_auth.sql
-- =====================================================================

CREATE TABLE IF NOT EXISTS public.pengguna (
    id_pengguna   serial PRIMARY KEY,
    id_staf       integer NOT NULL REFERENCES public.staf(id_staf) ON DELETE CASCADE,
    username      varchar(50) NOT NULL UNIQUE,
    password_hash varchar(255) NOT NULL,
    role          varchar(20) NOT NULL,
    aktif         boolean NOT NULL DEFAULT true,
    CONSTRAINT pengguna_role_check
        CHECK (role IN ('marketing', 'akuntan', 'gudang', 'manajer'))
);

CREATE INDEX IF NOT EXISTS idx_pengguna_username ON public.pengguna (username);
