-- =====================================================================
-- 03_perbaikan_data.sql — memperbaiki nilai yang salah ketik di data contoh
-- Jalankan: psql -U postgres -d nogopatmolo_data -f sql/03_perbaikan_data.sql
-- =====================================================================

BEGIN;

-- Satuan "pcss" (salah ketik) → "pcs"
UPDATE public.material SET satuan = 'pcs' WHERE satuan = 'pcss';

-- Nomor RAB yang tidak mengikuti format diganti jadi nomor urut berikutnya
-- yang masih kosong, supaya penomoran otomatis tidak melompat.
UPDATE public.repair_list_utama
   SET nomor_rab = 'RAB/2026/004'
 WHERE nomor_rab !~ '^RAB/[0-9]{4}/[0-9]+$'
   AND NOT EXISTS (SELECT 1 FROM public.repair_list_utama WHERE nomor_rab = 'RAB/2026/004');

COMMIT;
