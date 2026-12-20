BEGIN;

UPDATE public.material SET satuan = 'pcs' WHERE satuan = 'pcss';

UPDATE public.repair_list_utama
   SET nomor_rab = 'RAB/2026/004'
 WHERE nomor_rab !~ '^RAB/[0-9]{4}/[0-9]+$'
   AND NOT EXISTS (SELECT 1 FROM public.repair_list_utama WHERE nomor_rab = 'RAB/2026/004');

COMMIT;
