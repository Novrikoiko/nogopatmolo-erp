BEGIN;

SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;

CREATE TABLE public.barang_keluar (
    id_transaksi integer NOT NULL,
    no_form_pb character varying(30) NOT NULL,
    id_repair_list integer NOT NULL,
    no_item integer NOT NULL
);

CREATE TABLE public.barang_masuk (
    id_transaksi integer NOT NULL,
    no_hpb character varying(30) NOT NULL,
    id_pembelian integer NOT NULL
);

CREATE TABLE public.customer (
    id_customer integer NOT NULL,
    nama_customer character varying(100) NOT NULL,
    alamat character varying(200),
    telepon character varying(20),
    email character varying(100)
);

CREATE SEQUENCE public.customer_id_customer_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.customer_id_customer_seq OWNED BY public.customer.id_customer;

CREATE TABLE public.detail_pembelian (
    id_pembelian integer NOT NULL,
    no_item integer NOT NULL,
    jumlah numeric(12,2) NOT NULL,
    harga_satuan numeric(15,2) NOT NULL,
    id_material integer NOT NULL,
    CONSTRAINT detail_pembelian_harga_satuan_check CHECK ((harga_satuan > (0)::numeric)),
    CONSTRAINT detail_pembelian_jumlah_check CHECK ((jumlah > (0)::numeric))
);

CREATE TABLE public.detail_repair_list (
    id_repair_list integer NOT NULL,
    no_item integer NOT NULL,
    jenis_item character varying(10) NOT NULL,
    jumlah_diminta numeric(12,2) NOT NULL,
    id_material integer,
    id_jasa integer,
    CONSTRAINT detail_repair_list_check CHECK ((((id_material IS NOT NULL) AND (id_jasa IS NULL)) OR ((id_material IS NULL) AND (id_jasa IS NOT NULL)))),
    CONSTRAINT detail_repair_list_jenis_item_check CHECK (((jenis_item)::text = ANY ((ARRAY['Material'::character varying, 'Jasa'::character varying])::text[]))),
    CONSTRAINT detail_repair_list_jumlah_diminta_check CHECK ((jumlah_diminta > (0)::numeric))
);

CREATE TABLE public.hpp (
    id_proyek integer NOT NULL,
    versi integer NOT NULL,
    tgl_hitung timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    total_material numeric(15,2) DEFAULT 0 NOT NULL,
    total_jasa numeric(15,2) DEFAULT 0 NOT NULL,
    total_hpp numeric(15,2) DEFAULT 0 NOT NULL,
    status_hpp character varying(10) DEFAULT 'Draft'::character varying NOT NULL,
    id_staf_akuntan integer NOT NULL,
    CONSTRAINT hpp_status_hpp_check CHECK (((status_hpp)::text = ANY ((ARRAY['Draft'::character varying, 'Final'::character varying])::text[]))),
    CONSTRAINT hpp_total_hpp_check CHECK ((total_hpp >= (0)::numeric)),
    CONSTRAINT hpp_total_jasa_check CHECK ((total_jasa >= (0)::numeric)),
    CONSTRAINT hpp_total_material_check CHECK ((total_material >= (0)::numeric))
);

CREATE TABLE public.invoice (
    no_invoice character varying(20) NOT NULL,
    jenis_invoice character varying(20) NOT NULL,
    tgl_terbit date NOT NULL,
    nominal numeric(15,2) NOT NULL,
    status_bayar character varying(20) DEFAULT 'Belum Bayar'::character varying NOT NULL,
    id_proyek integer NOT NULL,
    versi_hpp integer NOT NULL,
    CONSTRAINT invoice_jenis_invoice_check CHECK (((jenis_invoice)::text = ANY ((ARRAY['DP'::character varying, 'Termin'::character varying, 'Pelunasan'::character varying])::text[]))),
    CONSTRAINT invoice_nominal_check CHECK ((nominal >= (0)::numeric)),
    CONSTRAINT invoice_status_bayar_check CHECK (((status_bayar)::text = ANY ((ARRAY['Belum Bayar'::character varying, 'Sebagian'::character varying, 'Lunas'::character varying])::text[])))
);

CREATE TABLE public.jasa_pekerjaan (
    id_jasa integer NOT NULL,
    nama_jasa character varying(100) NOT NULL,
    satuan character varying(20) NOT NULL,
    tarif_standar numeric(15,2) DEFAULT 0 NOT NULL,
    CONSTRAINT jasa_pekerjaan_tarif_standar_check CHECK ((tarif_standar >= (0)::numeric))
);

CREATE SEQUENCE public.jasa_pekerjaan_id_jasa_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.jasa_pekerjaan_id_jasa_seq OWNED BY public.jasa_pekerjaan.id_jasa;

CREATE TABLE public.material (
    id_material integer NOT NULL,
    nama_material character varying(100) NOT NULL,
    satuan character varying(20) NOT NULL,
    harga_satuan_terkini numeric(15,2) DEFAULT 0 NOT NULL,
    CONSTRAINT material_harga_satuan_terkini_check CHECK ((harga_satuan_terkini >= (0)::numeric))
);

CREATE SEQUENCE public.material_id_material_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.material_id_material_seq OWNED BY public.material.id_material;

CREATE TABLE public.pemakaian_jasa (
    id_proyek integer NOT NULL,
    no_urut integer NOT NULL,
    volume numeric(12,2) NOT NULL,
    tarif_aktual numeric(15,2) NOT NULL,
    tgl_pekerjaan date NOT NULL,
    id_jasa integer NOT NULL,
    CONSTRAINT pemakaian_jasa_tarif_aktual_check CHECK ((tarif_aktual >= (0)::numeric)),
    CONSTRAINT pemakaian_jasa_volume_check CHECK ((volume > (0)::numeric))
);

CREATE TABLE public.pemasok (
    id_pemasok integer NOT NULL,
    nama_pemasok character varying(100) NOT NULL,
    alamat character varying(200),
    telepon character varying(20)
);

CREATE SEQUENCE public.pemasok_id_pemasok_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.pemasok_id_pemasok_seq OWNED BY public.pemasok.id_pemasok;

CREATE TABLE public.pembelian (
    id_pembelian integer NOT NULL,
    tgl_pembelian date NOT NULL,
    total_nominal numeric(15,2) DEFAULT 0 NOT NULL,
    status_pembelian character varying(20) DEFAULT 'Diajukan'::character varying NOT NULL,
    id_pemasok integer NOT NULL,
    id_repair_list integer NOT NULL,
    id_staf_pemohon integer NOT NULL,
    id_staf_penyetuju integer,
    CONSTRAINT pembelian_status_pembelian_check CHECK (((status_pembelian)::text = ANY ((ARRAY['Diajukan'::character varying, 'Disetujui'::character varying, 'Dipesan'::character varying, 'Diterima'::character varying, 'Dibatalkan'::character varying])::text[]))),
    CONSTRAINT pembelian_total_nominal_check CHECK ((total_nominal >= (0)::numeric))
);

CREATE SEQUENCE public.pembelian_id_pembelian_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.pembelian_id_pembelian_seq OWNED BY public.pembelian.id_pembelian;

CREATE TABLE public.persediaan (
    id_material integer NOT NULL,
    kode_lokasi character varying(20) NOT NULL,
    jumlah_stok numeric(12,2) DEFAULT 0 NOT NULL,
    tgl_update timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT persediaan_jumlah_stok_check CHECK ((jumlah_stok >= (0)::numeric))
);

CREATE TABLE public.proyek (
    id_proyek integer NOT NULL,
    nama_kapal character varying(100) NOT NULL,
    lokasi_dock character varying(100),
    tgl_permintaan date NOT NULL,
    status_proyek character varying(20) DEFAULT 'Diminta'::character varying NOT NULL,
    id_customer integer NOT NULL,
    id_staf_marketing integer NOT NULL,
    CONSTRAINT proyek_status_proyek_check CHECK (((status_proyek)::text = ANY ((ARRAY['Diminta'::character varying, 'Berjalan'::character varying, 'Selesai'::character varying, 'Ditagih'::character varying])::text[])))
);

CREATE SEQUENCE public.proyek_id_proyek_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.proyek_id_proyek_seq OWNED BY public.proyek.id_proyek;

CREATE TABLE public.repair_list (
    id_repair_list integer NOT NULL,
    tgl_dibuat date DEFAULT CURRENT_DATE NOT NULL,
    status_persetujuan character varying(20) DEFAULT 'Menunggu'::character varying NOT NULL,
    id_proyek integer NOT NULL,
    CONSTRAINT repair_list_status_persetujuan_check CHECK (((status_persetujuan)::text = ANY ((ARRAY['Menunggu'::character varying, 'Disetujui'::character varying, 'Ditolak'::character varying])::text[])))
);

CREATE SEQUENCE public.repair_list_id_repair_list_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.repair_list_id_repair_list_seq OWNED BY public.repair_list.id_repair_list;

CREATE TABLE public.repair_list_tambahan (
    id_repair_list integer NOT NULL,
    no_tambahan integer NOT NULL,
    alasan_tambahan character varying(255) NOT NULL
);

CREATE TABLE public.repair_list_utama (
    id_repair_list integer NOT NULL,
    nomor_rab character varying(30) NOT NULL
);

CREATE TABLE public.riwayat_status_proyek (
    id_proyek integer NOT NULL,
    no_urut integer NOT NULL,
    status_baru character varying(20) NOT NULL,
    tgl_perubahan timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);

CREATE TABLE public.staf (
    id_staf integer NOT NULL,
    nama character varying(100) NOT NULL,
    jabatan character varying(50) NOT NULL,
    divisi character varying(50) NOT NULL,
    id_atasan integer
);

CREATE SEQUENCE public.staf_id_staf_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.staf_id_staf_seq OWNED BY public.staf.id_staf;

CREATE TABLE public.transaksi_barang (
    id_transaksi integer NOT NULL,
    tgl_transaksi timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    jumlah numeric(12,2) NOT NULL,
    harga_satuan_tercatat numeric(15,2) NOT NULL,
    id_material integer NOT NULL,
    id_staf_input integer NOT NULL,
    id_staf_penyetuju integer,
    CONSTRAINT transaksi_barang_harga_satuan_tercatat_check CHECK ((harga_satuan_tercatat >= (0)::numeric)),
    CONSTRAINT transaksi_barang_jumlah_check CHECK ((jumlah > (0)::numeric))
);

CREATE SEQUENCE public.transaksi_barang_id_transaksi_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;

ALTER SEQUENCE public.transaksi_barang_id_transaksi_seq OWNED BY public.transaksi_barang.id_transaksi;

ALTER TABLE ONLY public.customer ALTER COLUMN id_customer SET DEFAULT nextval('public.customer_id_customer_seq'::regclass);

ALTER TABLE ONLY public.jasa_pekerjaan ALTER COLUMN id_jasa SET DEFAULT nextval('public.jasa_pekerjaan_id_jasa_seq'::regclass);

ALTER TABLE ONLY public.material ALTER COLUMN id_material SET DEFAULT nextval('public.material_id_material_seq'::regclass);

ALTER TABLE ONLY public.pemasok ALTER COLUMN id_pemasok SET DEFAULT nextval('public.pemasok_id_pemasok_seq'::regclass);

ALTER TABLE ONLY public.pembelian ALTER COLUMN id_pembelian SET DEFAULT nextval('public.pembelian_id_pembelian_seq'::regclass);

ALTER TABLE ONLY public.proyek ALTER COLUMN id_proyek SET DEFAULT nextval('public.proyek_id_proyek_seq'::regclass);

ALTER TABLE ONLY public.repair_list ALTER COLUMN id_repair_list SET DEFAULT nextval('public.repair_list_id_repair_list_seq'::regclass);

ALTER TABLE ONLY public.staf ALTER COLUMN id_staf SET DEFAULT nextval('public.staf_id_staf_seq'::regclass);

ALTER TABLE ONLY public.transaksi_barang ALTER COLUMN id_transaksi SET DEFAULT nextval('public.transaksi_barang_id_transaksi_seq'::regclass);

ALTER TABLE ONLY public.barang_keluar
    ADD CONSTRAINT barang_keluar_pkey PRIMARY KEY (id_transaksi);

ALTER TABLE ONLY public.barang_masuk
    ADD CONSTRAINT barang_masuk_no_hpb_key UNIQUE (no_hpb);

ALTER TABLE ONLY public.barang_masuk
    ADD CONSTRAINT barang_masuk_pkey PRIMARY KEY (id_transaksi);

ALTER TABLE ONLY public.customer
    ADD CONSTRAINT customer_email_key UNIQUE (email);

ALTER TABLE ONLY public.customer
    ADD CONSTRAINT customer_pkey PRIMARY KEY (id_customer);

ALTER TABLE ONLY public.detail_pembelian
    ADD CONSTRAINT detail_pembelian_pkey PRIMARY KEY (id_pembelian, no_item);

ALTER TABLE ONLY public.detail_repair_list
    ADD CONSTRAINT detail_repair_list_pkey PRIMARY KEY (id_repair_list, no_item);

ALTER TABLE ONLY public.hpp
    ADD CONSTRAINT hpp_pkey PRIMARY KEY (id_proyek, versi);

ALTER TABLE ONLY public.invoice
    ADD CONSTRAINT invoice_pkey PRIMARY KEY (no_invoice);

ALTER TABLE ONLY public.jasa_pekerjaan
    ADD CONSTRAINT jasa_pekerjaan_pkey PRIMARY KEY (id_jasa);

ALTER TABLE ONLY public.material
    ADD CONSTRAINT material_pkey PRIMARY KEY (id_material);

ALTER TABLE ONLY public.pemakaian_jasa
    ADD CONSTRAINT pemakaian_jasa_pkey PRIMARY KEY (id_proyek, no_urut);

ALTER TABLE ONLY public.pemasok
    ADD CONSTRAINT pemasok_pkey PRIMARY KEY (id_pemasok);

ALTER TABLE ONLY public.pembelian
    ADD CONSTRAINT pembelian_pkey PRIMARY KEY (id_pembelian);

ALTER TABLE ONLY public.persediaan
    ADD CONSTRAINT persediaan_pkey PRIMARY KEY (id_material, kode_lokasi);

ALTER TABLE ONLY public.proyek
    ADD CONSTRAINT proyek_pkey PRIMARY KEY (id_proyek);

ALTER TABLE ONLY public.repair_list
    ADD CONSTRAINT repair_list_pkey PRIMARY KEY (id_repair_list);

ALTER TABLE ONLY public.repair_list_tambahan
    ADD CONSTRAINT repair_list_tambahan_pkey PRIMARY KEY (id_repair_list);

ALTER TABLE ONLY public.repair_list_utama
    ADD CONSTRAINT repair_list_utama_nomor_rab_key UNIQUE (nomor_rab);

ALTER TABLE ONLY public.repair_list_utama
    ADD CONSTRAINT repair_list_utama_pkey PRIMARY KEY (id_repair_list);

ALTER TABLE ONLY public.riwayat_status_proyek
    ADD CONSTRAINT riwayat_status_proyek_pkey PRIMARY KEY (id_proyek, no_urut);

ALTER TABLE ONLY public.staf
    ADD CONSTRAINT staf_pkey PRIMARY KEY (id_staf);

ALTER TABLE ONLY public.transaksi_barang
    ADD CONSTRAINT transaksi_barang_pkey PRIMARY KEY (id_transaksi);

CREATE INDEX idx_material_nama ON public.material USING btree (nama_material);

CREATE INDEX idx_pembelian_tgl ON public.pembelian USING btree (tgl_pembelian);

CREATE INDEX idx_proyek_status ON public.proyek USING btree (status_proyek);

CREATE INDEX idx_transaksi_tgl ON public.transaksi_barang USING btree (tgl_transaksi);

ALTER TABLE ONLY public.barang_keluar
    ADD CONSTRAINT barang_keluar_id_repair_list_no_item_fkey FOREIGN KEY (id_repair_list, no_item) REFERENCES public.detail_repair_list(id_repair_list, no_item);

ALTER TABLE ONLY public.barang_keluar
    ADD CONSTRAINT barang_keluar_id_transaksi_fkey FOREIGN KEY (id_transaksi) REFERENCES public.transaksi_barang(id_transaksi);

ALTER TABLE ONLY public.barang_masuk
    ADD CONSTRAINT barang_masuk_id_pembelian_fkey FOREIGN KEY (id_pembelian) REFERENCES public.pembelian(id_pembelian);

ALTER TABLE ONLY public.barang_masuk
    ADD CONSTRAINT barang_masuk_id_transaksi_fkey FOREIGN KEY (id_transaksi) REFERENCES public.transaksi_barang(id_transaksi);

ALTER TABLE ONLY public.detail_pembelian
    ADD CONSTRAINT detail_pembelian_id_material_fkey FOREIGN KEY (id_material) REFERENCES public.material(id_material);

ALTER TABLE ONLY public.detail_pembelian
    ADD CONSTRAINT detail_pembelian_id_pembelian_fkey FOREIGN KEY (id_pembelian) REFERENCES public.pembelian(id_pembelian);

ALTER TABLE ONLY public.detail_repair_list
    ADD CONSTRAINT detail_repair_list_id_jasa_fkey FOREIGN KEY (id_jasa) REFERENCES public.jasa_pekerjaan(id_jasa);

ALTER TABLE ONLY public.detail_repair_list
    ADD CONSTRAINT detail_repair_list_id_material_fkey FOREIGN KEY (id_material) REFERENCES public.material(id_material);

ALTER TABLE ONLY public.detail_repair_list
    ADD CONSTRAINT detail_repair_list_id_repair_list_fkey FOREIGN KEY (id_repair_list) REFERENCES public.repair_list(id_repair_list);

ALTER TABLE ONLY public.hpp
    ADD CONSTRAINT hpp_id_proyek_fkey FOREIGN KEY (id_proyek) REFERENCES public.proyek(id_proyek);

ALTER TABLE ONLY public.hpp
    ADD CONSTRAINT hpp_id_staf_akuntan_fkey FOREIGN KEY (id_staf_akuntan) REFERENCES public.staf(id_staf);

ALTER TABLE ONLY public.invoice
    ADD CONSTRAINT invoice_id_proyek_versi_hpp_fkey FOREIGN KEY (id_proyek, versi_hpp) REFERENCES public.hpp(id_proyek, versi);

ALTER TABLE ONLY public.pemakaian_jasa
    ADD CONSTRAINT pemakaian_jasa_id_jasa_fkey FOREIGN KEY (id_jasa) REFERENCES public.jasa_pekerjaan(id_jasa);

ALTER TABLE ONLY public.pemakaian_jasa
    ADD CONSTRAINT pemakaian_jasa_id_proyek_fkey FOREIGN KEY (id_proyek) REFERENCES public.proyek(id_proyek);

ALTER TABLE ONLY public.pembelian
    ADD CONSTRAINT pembelian_id_pemasok_fkey FOREIGN KEY (id_pemasok) REFERENCES public.pemasok(id_pemasok);

ALTER TABLE ONLY public.pembelian
    ADD CONSTRAINT pembelian_id_repair_list_fkey FOREIGN KEY (id_repair_list) REFERENCES public.repair_list(id_repair_list);

ALTER TABLE ONLY public.pembelian
    ADD CONSTRAINT pembelian_id_staf_pemohon_fkey FOREIGN KEY (id_staf_pemohon) REFERENCES public.staf(id_staf);

ALTER TABLE ONLY public.pembelian
    ADD CONSTRAINT pembelian_id_staf_penyetuju_fkey FOREIGN KEY (id_staf_penyetuju) REFERENCES public.staf(id_staf);

ALTER TABLE ONLY public.persediaan
    ADD CONSTRAINT persediaan_id_material_fkey FOREIGN KEY (id_material) REFERENCES public.material(id_material);

ALTER TABLE ONLY public.proyek
    ADD CONSTRAINT proyek_id_customer_fkey FOREIGN KEY (id_customer) REFERENCES public.customer(id_customer);

ALTER TABLE ONLY public.proyek
    ADD CONSTRAINT proyek_id_staf_marketing_fkey FOREIGN KEY (id_staf_marketing) REFERENCES public.staf(id_staf);

ALTER TABLE ONLY public.repair_list
    ADD CONSTRAINT repair_list_id_proyek_fkey FOREIGN KEY (id_proyek) REFERENCES public.proyek(id_proyek);

ALTER TABLE ONLY public.repair_list_tambahan
    ADD CONSTRAINT repair_list_tambahan_id_repair_list_fkey FOREIGN KEY (id_repair_list) REFERENCES public.repair_list(id_repair_list);

ALTER TABLE ONLY public.repair_list_utama
    ADD CONSTRAINT repair_list_utama_id_repair_list_fkey FOREIGN KEY (id_repair_list) REFERENCES public.repair_list(id_repair_list);

ALTER TABLE ONLY public.riwayat_status_proyek
    ADD CONSTRAINT riwayat_status_proyek_id_proyek_fkey FOREIGN KEY (id_proyek) REFERENCES public.proyek(id_proyek);

ALTER TABLE ONLY public.staf
    ADD CONSTRAINT staf_id_atasan_fkey FOREIGN KEY (id_atasan) REFERENCES public.staf(id_staf);

ALTER TABLE ONLY public.transaksi_barang
    ADD CONSTRAINT transaksi_barang_id_material_fkey FOREIGN KEY (id_material) REFERENCES public.material(id_material);

ALTER TABLE ONLY public.transaksi_barang
    ADD CONSTRAINT transaksi_barang_id_staf_input_fkey FOREIGN KEY (id_staf_input) REFERENCES public.staf(id_staf);

ALTER TABLE ONLY public.transaksi_barang
    ADD CONSTRAINT transaksi_barang_id_staf_penyetuju_fkey FOREIGN KEY (id_staf_penyetuju) REFERENCES public.staf(id_staf);

COMMIT;
