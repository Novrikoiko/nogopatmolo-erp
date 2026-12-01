-- =====================================================================
-- 00_skema.sql - Skema 20 tabel ERP Reparasi Kapal
--
-- Berisi 20 tabel hasil perancangan fisik (Fase 3): entitas kuat, entitas
-- lemah, subclass, relasi rekursif, dan seluruh constraint.
--
-- Tabel `pengguna` TIDAK ada di sini karena dibuat terpisah oleh
-- 01_auth.sql (tabel autentikasi tambahan di luar rancangan awal).
--
-- Urutan setup lengkap:
--   1. CREATE DATABASE nogopatmolo_data;
--   2. psql -d nogopatmolo_data -f sql/00_skema.sql
--   3. psql -d nogopatmolo_data -f sql/01_auth.sql
--   4. psql -d nogopatmolo_data -f sql/02_seed.sql
--   5. psql -d nogopatmolo_data -f sql/03_perbaikan_data.sql
-- =====================================================================

BEGIN;

--
-- PostgreSQL database dump
--


-- Dumped from database version 18.6
-- Dumped by pg_dump version 18.6

SET client_encoding = 'UTF8';
SET standard_conforming_strings = on;



--
-- Name: barang_keluar; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.barang_keluar (
    id_transaksi integer NOT NULL,
    no_form_pb character varying(30) NOT NULL,
    id_repair_list integer NOT NULL,
    no_item integer NOT NULL
);


--
-- Name: barang_masuk; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.barang_masuk (
    id_transaksi integer NOT NULL,
    no_hpb character varying(30) NOT NULL,
    id_pembelian integer NOT NULL
);


--
-- Name: customer; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.customer (
    id_customer integer NOT NULL,
    nama_customer character varying(100) NOT NULL,
    alamat character varying(200),
    telepon character varying(20),
    email character varying(100)
);


--
-- Name: customer_id_customer_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.customer_id_customer_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: customer_id_customer_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.customer_id_customer_seq OWNED BY public.customer.id_customer;


--
-- Name: detail_pembelian; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.detail_pembelian (
    id_pembelian integer NOT NULL,
    no_item integer NOT NULL,
    jumlah numeric(12,2) NOT NULL,
    harga_satuan numeric(15,2) NOT NULL,
    id_material integer NOT NULL,
    CONSTRAINT detail_pembelian_harga_satuan_check CHECK ((harga_satuan > (0)::numeric)),
    CONSTRAINT detail_pembelian_jumlah_check CHECK ((jumlah > (0)::numeric))
);


--
-- Name: detail_repair_list; Type: TABLE; Schema: public; Owner: -
--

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


--
-- Name: hpp; Type: TABLE; Schema: public; Owner: -
--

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


--
-- Name: invoice; Type: TABLE; Schema: public; Owner: -
--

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


--
-- Name: jasa_pekerjaan; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.jasa_pekerjaan (
    id_jasa integer NOT NULL,
    nama_jasa character varying(100) NOT NULL,
    satuan character varying(20) NOT NULL,
    tarif_standar numeric(15,2) DEFAULT 0 NOT NULL,
    CONSTRAINT jasa_pekerjaan_tarif_standar_check CHECK ((tarif_standar >= (0)::numeric))
);


--
-- Name: jasa_pekerjaan_id_jasa_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.jasa_pekerjaan_id_jasa_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: jasa_pekerjaan_id_jasa_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.jasa_pekerjaan_id_jasa_seq OWNED BY public.jasa_pekerjaan.id_jasa;


--
-- Name: material; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.material (
    id_material integer NOT NULL,
    nama_material character varying(100) NOT NULL,
    satuan character varying(20) NOT NULL,
    harga_satuan_terkini numeric(15,2) DEFAULT 0 NOT NULL,
    CONSTRAINT material_harga_satuan_terkini_check CHECK ((harga_satuan_terkini >= (0)::numeric))
);


--
-- Name: material_id_material_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.material_id_material_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: material_id_material_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.material_id_material_seq OWNED BY public.material.id_material;


--
-- Name: pemakaian_jasa; Type: TABLE; Schema: public; Owner: -
--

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


--
-- Name: pemasok; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.pemasok (
    id_pemasok integer NOT NULL,
    nama_pemasok character varying(100) NOT NULL,
    alamat character varying(200),
    telepon character varying(20)
);


--
-- Name: pemasok_id_pemasok_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.pemasok_id_pemasok_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: pemasok_id_pemasok_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.pemasok_id_pemasok_seq OWNED BY public.pemasok.id_pemasok;


--
-- Name: pembelian; Type: TABLE; Schema: public; Owner: -
--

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


--
-- Name: pembelian_id_pembelian_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.pembelian_id_pembelian_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: pembelian_id_pembelian_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.pembelian_id_pembelian_seq OWNED BY public.pembelian.id_pembelian;


--
-- Name: pengguna_id_pengguna_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.pengguna_id_pengguna_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: persediaan; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.persediaan (
    id_material integer NOT NULL,
    kode_lokasi character varying(20) NOT NULL,
    jumlah_stok numeric(12,2) DEFAULT 0 NOT NULL,
    tgl_update timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL,
    CONSTRAINT persediaan_jumlah_stok_check CHECK ((jumlah_stok >= (0)::numeric))
);


--
-- Name: proyek; Type: TABLE; Schema: public; Owner: -
--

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


--
-- Name: proyek_id_proyek_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.proyek_id_proyek_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: proyek_id_proyek_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.proyek_id_proyek_seq OWNED BY public.proyek.id_proyek;


--
-- Name: repair_list; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.repair_list (
    id_repair_list integer NOT NULL,
    tgl_dibuat date DEFAULT CURRENT_DATE NOT NULL,
    status_persetujuan character varying(20) DEFAULT 'Menunggu'::character varying NOT NULL,
    id_proyek integer NOT NULL,
    CONSTRAINT repair_list_status_persetujuan_check CHECK (((status_persetujuan)::text = ANY ((ARRAY['Menunggu'::character varying, 'Disetujui'::character varying, 'Ditolak'::character varying])::text[])))
);


--
-- Name: repair_list_id_repair_list_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.repair_list_id_repair_list_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: repair_list_id_repair_list_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.repair_list_id_repair_list_seq OWNED BY public.repair_list.id_repair_list;


--
-- Name: repair_list_tambahan; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.repair_list_tambahan (
    id_repair_list integer NOT NULL,
    no_tambahan integer NOT NULL,
    alasan_tambahan character varying(255) NOT NULL
);


--
-- Name: repair_list_utama; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.repair_list_utama (
    id_repair_list integer NOT NULL,
    nomor_rab character varying(30) NOT NULL
);


--
-- Name: riwayat_status_proyek; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.riwayat_status_proyek (
    id_proyek integer NOT NULL,
    no_urut integer NOT NULL,
    status_baru character varying(20) NOT NULL,
    tgl_perubahan timestamp without time zone DEFAULT CURRENT_TIMESTAMP NOT NULL
);


--
-- Name: staf; Type: TABLE; Schema: public; Owner: -
--

CREATE TABLE public.staf (
    id_staf integer NOT NULL,
    nama character varying(100) NOT NULL,
    jabatan character varying(50) NOT NULL,
    divisi character varying(50) NOT NULL,
    id_atasan integer
);


--
-- Name: staf_id_staf_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.staf_id_staf_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: staf_id_staf_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.staf_id_staf_seq OWNED BY public.staf.id_staf;


--
-- Name: transaksi_barang; Type: TABLE; Schema: public; Owner: -
--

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


--
-- Name: transaksi_barang_id_transaksi_seq; Type: SEQUENCE; Schema: public; Owner: -
--

CREATE SEQUENCE public.transaksi_barang_id_transaksi_seq
    AS integer
    START WITH 1
    INCREMENT BY 1
    NO MINVALUE
    NO MAXVALUE
    CACHE 1;


--
-- Name: transaksi_barang_id_transaksi_seq; Type: SEQUENCE OWNED BY; Schema: public; Owner: -
--

ALTER SEQUENCE public.transaksi_barang_id_transaksi_seq OWNED BY public.transaksi_barang.id_transaksi;


--
-- Name: customer id_customer; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer ALTER COLUMN id_customer SET DEFAULT nextval('public.customer_id_customer_seq'::regclass);


--
-- Name: jasa_pekerjaan id_jasa; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.jasa_pekerjaan ALTER COLUMN id_jasa SET DEFAULT nextval('public.jasa_pekerjaan_id_jasa_seq'::regclass);


--
-- Name: material id_material; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.material ALTER COLUMN id_material SET DEFAULT nextval('public.material_id_material_seq'::regclass);


--
-- Name: pemasok id_pemasok; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pemasok ALTER COLUMN id_pemasok SET DEFAULT nextval('public.pemasok_id_pemasok_seq'::regclass);


--
-- Name: pembelian id_pembelian; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pembelian ALTER COLUMN id_pembelian SET DEFAULT nextval('public.pembelian_id_pembelian_seq'::regclass);


--
-- Name: proyek id_proyek; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.proyek ALTER COLUMN id_proyek SET DEFAULT nextval('public.proyek_id_proyek_seq'::regclass);


--
-- Name: repair_list id_repair_list; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.repair_list ALTER COLUMN id_repair_list SET DEFAULT nextval('public.repair_list_id_repair_list_seq'::regclass);


--
-- Name: staf id_staf; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.staf ALTER COLUMN id_staf SET DEFAULT nextval('public.staf_id_staf_seq'::regclass);


--
-- Name: transaksi_barang id_transaksi; Type: DEFAULT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.transaksi_barang ALTER COLUMN id_transaksi SET DEFAULT nextval('public.transaksi_barang_id_transaksi_seq'::regclass);


--
-- Name: barang_keluar barang_keluar_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.barang_keluar
    ADD CONSTRAINT barang_keluar_pkey PRIMARY KEY (id_transaksi);


--
-- Name: barang_masuk barang_masuk_no_hpb_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.barang_masuk
    ADD CONSTRAINT barang_masuk_no_hpb_key UNIQUE (no_hpb);


--
-- Name: barang_masuk barang_masuk_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.barang_masuk
    ADD CONSTRAINT barang_masuk_pkey PRIMARY KEY (id_transaksi);


--
-- Name: customer customer_email_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer
    ADD CONSTRAINT customer_email_key UNIQUE (email);


--
-- Name: customer customer_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.customer
    ADD CONSTRAINT customer_pkey PRIMARY KEY (id_customer);


--
-- Name: detail_pembelian detail_pembelian_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detail_pembelian
    ADD CONSTRAINT detail_pembelian_pkey PRIMARY KEY (id_pembelian, no_item);


--
-- Name: detail_repair_list detail_repair_list_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detail_repair_list
    ADD CONSTRAINT detail_repair_list_pkey PRIMARY KEY (id_repair_list, no_item);


--
-- Name: hpp hpp_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.hpp
    ADD CONSTRAINT hpp_pkey PRIMARY KEY (id_proyek, versi);


--
-- Name: invoice invoice_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice
    ADD CONSTRAINT invoice_pkey PRIMARY KEY (no_invoice);


--
-- Name: jasa_pekerjaan jasa_pekerjaan_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.jasa_pekerjaan
    ADD CONSTRAINT jasa_pekerjaan_pkey PRIMARY KEY (id_jasa);


--
-- Name: material material_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.material
    ADD CONSTRAINT material_pkey PRIMARY KEY (id_material);


--
-- Name: pemakaian_jasa pemakaian_jasa_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pemakaian_jasa
    ADD CONSTRAINT pemakaian_jasa_pkey PRIMARY KEY (id_proyek, no_urut);


--
-- Name: pemasok pemasok_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pemasok
    ADD CONSTRAINT pemasok_pkey PRIMARY KEY (id_pemasok);


--
-- Name: pembelian pembelian_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pembelian
    ADD CONSTRAINT pembelian_pkey PRIMARY KEY (id_pembelian);


--
-- Name: persediaan persediaan_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.persediaan
    ADD CONSTRAINT persediaan_pkey PRIMARY KEY (id_material, kode_lokasi);


--
-- Name: proyek proyek_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.proyek
    ADD CONSTRAINT proyek_pkey PRIMARY KEY (id_proyek);


--
-- Name: repair_list repair_list_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.repair_list
    ADD CONSTRAINT repair_list_pkey PRIMARY KEY (id_repair_list);


--
-- Name: repair_list_tambahan repair_list_tambahan_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.repair_list_tambahan
    ADD CONSTRAINT repair_list_tambahan_pkey PRIMARY KEY (id_repair_list);


--
-- Name: repair_list_utama repair_list_utama_nomor_rab_key; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.repair_list_utama
    ADD CONSTRAINT repair_list_utama_nomor_rab_key UNIQUE (nomor_rab);


--
-- Name: repair_list_utama repair_list_utama_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.repair_list_utama
    ADD CONSTRAINT repair_list_utama_pkey PRIMARY KEY (id_repair_list);


--
-- Name: riwayat_status_proyek riwayat_status_proyek_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.riwayat_status_proyek
    ADD CONSTRAINT riwayat_status_proyek_pkey PRIMARY KEY (id_proyek, no_urut);


--
-- Name: staf staf_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.staf
    ADD CONSTRAINT staf_pkey PRIMARY KEY (id_staf);


--
-- Name: transaksi_barang transaksi_barang_pkey; Type: CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.transaksi_barang
    ADD CONSTRAINT transaksi_barang_pkey PRIMARY KEY (id_transaksi);


--
-- Name: idx_material_nama; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_material_nama ON public.material USING btree (nama_material);


--
-- Name: idx_pembelian_tgl; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_pembelian_tgl ON public.pembelian USING btree (tgl_pembelian);


--
-- Name: idx_proyek_status; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_proyek_status ON public.proyek USING btree (status_proyek);


--
-- Name: idx_transaksi_tgl; Type: INDEX; Schema: public; Owner: -
--

CREATE INDEX idx_transaksi_tgl ON public.transaksi_barang USING btree (tgl_transaksi);


--
-- Name: barang_keluar barang_keluar_id_repair_list_no_item_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.barang_keluar
    ADD CONSTRAINT barang_keluar_id_repair_list_no_item_fkey FOREIGN KEY (id_repair_list, no_item) REFERENCES public.detail_repair_list(id_repair_list, no_item);


--
-- Name: barang_keluar barang_keluar_id_transaksi_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.barang_keluar
    ADD CONSTRAINT barang_keluar_id_transaksi_fkey FOREIGN KEY (id_transaksi) REFERENCES public.transaksi_barang(id_transaksi);


--
-- Name: barang_masuk barang_masuk_id_pembelian_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.barang_masuk
    ADD CONSTRAINT barang_masuk_id_pembelian_fkey FOREIGN KEY (id_pembelian) REFERENCES public.pembelian(id_pembelian);


--
-- Name: barang_masuk barang_masuk_id_transaksi_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.barang_masuk
    ADD CONSTRAINT barang_masuk_id_transaksi_fkey FOREIGN KEY (id_transaksi) REFERENCES public.transaksi_barang(id_transaksi);


--
-- Name: detail_pembelian detail_pembelian_id_material_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detail_pembelian
    ADD CONSTRAINT detail_pembelian_id_material_fkey FOREIGN KEY (id_material) REFERENCES public.material(id_material);


--
-- Name: detail_pembelian detail_pembelian_id_pembelian_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detail_pembelian
    ADD CONSTRAINT detail_pembelian_id_pembelian_fkey FOREIGN KEY (id_pembelian) REFERENCES public.pembelian(id_pembelian);


--
-- Name: detail_repair_list detail_repair_list_id_jasa_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detail_repair_list
    ADD CONSTRAINT detail_repair_list_id_jasa_fkey FOREIGN KEY (id_jasa) REFERENCES public.jasa_pekerjaan(id_jasa);


--
-- Name: detail_repair_list detail_repair_list_id_material_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detail_repair_list
    ADD CONSTRAINT detail_repair_list_id_material_fkey FOREIGN KEY (id_material) REFERENCES public.material(id_material);


--
-- Name: detail_repair_list detail_repair_list_id_repair_list_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.detail_repair_list
    ADD CONSTRAINT detail_repair_list_id_repair_list_fkey FOREIGN KEY (id_repair_list) REFERENCES public.repair_list(id_repair_list);


--
-- Name: hpp hpp_id_proyek_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.hpp
    ADD CONSTRAINT hpp_id_proyek_fkey FOREIGN KEY (id_proyek) REFERENCES public.proyek(id_proyek);


--
-- Name: hpp hpp_id_staf_akuntan_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.hpp
    ADD CONSTRAINT hpp_id_staf_akuntan_fkey FOREIGN KEY (id_staf_akuntan) REFERENCES public.staf(id_staf);


--
-- Name: invoice invoice_id_proyek_versi_hpp_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.invoice
    ADD CONSTRAINT invoice_id_proyek_versi_hpp_fkey FOREIGN KEY (id_proyek, versi_hpp) REFERENCES public.hpp(id_proyek, versi);


--
-- Name: pemakaian_jasa pemakaian_jasa_id_jasa_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pemakaian_jasa
    ADD CONSTRAINT pemakaian_jasa_id_jasa_fkey FOREIGN KEY (id_jasa) REFERENCES public.jasa_pekerjaan(id_jasa);


--
-- Name: pemakaian_jasa pemakaian_jasa_id_proyek_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pemakaian_jasa
    ADD CONSTRAINT pemakaian_jasa_id_proyek_fkey FOREIGN KEY (id_proyek) REFERENCES public.proyek(id_proyek);


--
-- Name: pembelian pembelian_id_pemasok_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pembelian
    ADD CONSTRAINT pembelian_id_pemasok_fkey FOREIGN KEY (id_pemasok) REFERENCES public.pemasok(id_pemasok);


--
-- Name: pembelian pembelian_id_repair_list_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pembelian
    ADD CONSTRAINT pembelian_id_repair_list_fkey FOREIGN KEY (id_repair_list) REFERENCES public.repair_list(id_repair_list);


--
-- Name: pembelian pembelian_id_staf_pemohon_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pembelian
    ADD CONSTRAINT pembelian_id_staf_pemohon_fkey FOREIGN KEY (id_staf_pemohon) REFERENCES public.staf(id_staf);


--
-- Name: pembelian pembelian_id_staf_penyetuju_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.pembelian
    ADD CONSTRAINT pembelian_id_staf_penyetuju_fkey FOREIGN KEY (id_staf_penyetuju) REFERENCES public.staf(id_staf);


--
-- Name: persediaan persediaan_id_material_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.persediaan
    ADD CONSTRAINT persediaan_id_material_fkey FOREIGN KEY (id_material) REFERENCES public.material(id_material);


--
-- Name: proyek proyek_id_customer_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.proyek
    ADD CONSTRAINT proyek_id_customer_fkey FOREIGN KEY (id_customer) REFERENCES public.customer(id_customer);


--
-- Name: proyek proyek_id_staf_marketing_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.proyek
    ADD CONSTRAINT proyek_id_staf_marketing_fkey FOREIGN KEY (id_staf_marketing) REFERENCES public.staf(id_staf);


--
-- Name: repair_list repair_list_id_proyek_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.repair_list
    ADD CONSTRAINT repair_list_id_proyek_fkey FOREIGN KEY (id_proyek) REFERENCES public.proyek(id_proyek);


--
-- Name: repair_list_tambahan repair_list_tambahan_id_repair_list_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.repair_list_tambahan
    ADD CONSTRAINT repair_list_tambahan_id_repair_list_fkey FOREIGN KEY (id_repair_list) REFERENCES public.repair_list(id_repair_list);


--
-- Name: repair_list_utama repair_list_utama_id_repair_list_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.repair_list_utama
    ADD CONSTRAINT repair_list_utama_id_repair_list_fkey FOREIGN KEY (id_repair_list) REFERENCES public.repair_list(id_repair_list);


--
-- Name: riwayat_status_proyek riwayat_status_proyek_id_proyek_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.riwayat_status_proyek
    ADD CONSTRAINT riwayat_status_proyek_id_proyek_fkey FOREIGN KEY (id_proyek) REFERENCES public.proyek(id_proyek);


--
-- Name: staf staf_id_atasan_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.staf
    ADD CONSTRAINT staf_id_atasan_fkey FOREIGN KEY (id_atasan) REFERENCES public.staf(id_staf);


--
-- Name: transaksi_barang transaksi_barang_id_material_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.transaksi_barang
    ADD CONSTRAINT transaksi_barang_id_material_fkey FOREIGN KEY (id_material) REFERENCES public.material(id_material);


--
-- Name: transaksi_barang transaksi_barang_id_staf_input_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.transaksi_barang
    ADD CONSTRAINT transaksi_barang_id_staf_input_fkey FOREIGN KEY (id_staf_input) REFERENCES public.staf(id_staf);


--
-- Name: transaksi_barang transaksi_barang_id_staf_penyetuju_fkey; Type: FK CONSTRAINT; Schema: public; Owner: -
--

ALTER TABLE ONLY public.transaksi_barang
    ADD CONSTRAINT transaksi_barang_id_staf_penyetuju_fkey FOREIGN KEY (id_staf_penyetuju) REFERENCES public.staf(id_staf);


--
-- PostgreSQL database dump complete
--

COMMIT;
