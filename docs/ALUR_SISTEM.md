# Alur Sistem CSSD — Fisik & Software

Dokumen ini menjelaskan **apa yang terjadi pada alat secara fisik** di RS Kemenkes Surabaya
dan **apa yang dicatat sistem** di tiap langkahnya. Tujuannya supaya siapa pun yang
menjalankan, menguji, atau mengembangkan sistem ini paham alurnya tanpa harus bertanya.

> **Status dokumen: DRAF v3.** Disusun ulang dari kode (branch `fix/alur-cssd`) dan penjelasan tim,
> karena diagram draw.io aslinya hilang. Bagian bertanda **[KONFIRMASI]** masih perlu dicek
> dengan praktik nyata di CSSD.

---

## 1. Istilah (Glosarium)

> Versi di aplikasi: menu **Panduan Penggunaan → Istilah & status** (sumber: `app/Support/Glossary.php`, ada kolom pencarian). Ubah keduanya bersamaan. Daftar status lengkap ada di bagian 6 dan 7.

| Istilah | Arti | Contoh kode |
|---|---|---|
| **Unit** | Ruangan/instalasi pemilik alat. Ada dua jenis yang alurnya sedikit berbeda: **IBS** (Instalasi Bedah Sentral / kamar operasi) dan **unit lain** (rawat inap, IGD, ICU, poli). | — |
| **Order** | Tiket pengiriman alat kotor dari unit ke CSSD. Satu order = satu kali kirim (bisa beberapa box). | `DO-...` |
| **Deklarasi unit** | Daftar alat yang menurut unit ikut dikirim, diisi saat membuat order: **nama set/alat + jumlah**. Paket unit yang ikut dipilih otomatis oleh sistem (lihat 4.1a). Dipakai CSSD sebagai **pembanding** saat pendataan, bukan pengganti pendataan. | — |
| **Cara serah** | Cara alat kotor sampai ke CSSD: **Dijemput CSSD** (selalu untuk IBS) atau **Diantar Petugas Unit**. | — |
| **Foto bukti** | Foto kondisi alat kotor yang wajib diunggah unit saat membuat order. Fungsinya bukti visual bila ada selisih jumlah atau kerusakan. | — |
| **CITO** | Penanda order mendesak, wajib diisi jam alat dibutuhkan. CSSD mendahulukan order ini, termasuk menjalankan mesin plasma/EO walau isinya sedikit. Berlaku untuk IBS maupun unit lain. | — |
| **Pendataan** | Hitung dan cek fisik isi kiriman oleh CSSD, dibandingkan dengan deklarasi dan foto unit. Hasilnya adalah paket-paket yang mulai dilacak. | — |
| **Set** | Kumpulan alat dalam satu tray/kontainer yang isinya baku (mis. "Set Bedah Minor"). Susunannya diatur Admin di master Set Alat. | — |
| **Alat lepasan** | Alat yang diproses sendiri, bukan bagian set. | — |
| **Paket** | **Satu unit fisik yang dilacak dengan satu label.** Satu set = satu paket, satu alat lepasan = satu paket. Pendataan "Set Bedah Minor × 3" menghasilkan 3 paket, masing-masing dengan label sendiri. Paket berlaku **satu siklus** (kotor → steril → dipakai). Saat dikirim balik, alat yang sama dicatat sebagai paket baru. Di kode program: model `Package`, tabel `packages`, status `PackageStatus`. | `CSSD-7F3K9M2P` |
| **Siklus mesin (load)** | Satu kali mesin sterilisasi dijalankan, berisi beberapa paket sekaligus. Di dunia CSSD sering disebut "batch" atau "load", karena itu sistem ini **tidak** memakai kata "batch" untuk paket. Mencatat mesin, operator, jam, suhu, tekanan, lama paparan, hasil indikator kimia & biologi. | `LD-20261203-0001` |
| **Label steril** | Label yang ditempel saat pengemasan: QR kode paket, **indikator kimia** (berubah warna setelah masuk mesin steril), tanggal steril, dan **tanggal kedaluwarsa**. | — |
| **Kedaluwarsa steril (ED)** | Batas pakai paket, dihitung dari **tanggal paket masuk mesin**: **Autoclave & Plasma H2O2 6 bulan, EO 12 bulan**. | — |
| **Zona** | Kelompok besar status untuk tampilan unit: Kotor, Bersih, Siap Distribusi, Di Unit, Selesai/Tutup. | — |
| **Serah terima** | Dokumen pengantaran paket steril dari CSSD ke unit. | `PU-...` |
| **Ganti barcode** | Beberapa paket lama digabung jadi satu paket baru (mis. alat lepasan dirakit jadi set). Paket lama ditandai "Barcode Diganti" dan tetap tertaut ke paket baru. | — |
| **Jejak audit** | Catatan permanen tiap perpindahan status: dari, ke, siapa, kapan, metode input. Tidak bisa diubah atau dihapus. | — |
| **CSSD** | Central Sterile Supply Department — instalasi yang mencuci, mengemas, mensterilkan, dan mengantar alat medis. | — |
| **Lokasi pengambilan** | Tempat alat kotor diletakkan di unit. Daftarnya diatur Admin; unit bisa mengusulkan lokasi baru lewat form order. | — |
| **Stok unit** | Paket steril yang sedang dipegang unit (`Diterima Unit` / `Sedang Dipakai`). | — |
| **Sensitivitas bahan** | Ketahanan alat terhadap panas & air. Menentukan cara cuci, cara kering, dan metode sterilisasi default. | — |
| **Pemindahan massal** | Tombol di Dashboard CSSD untuk memindahkan semua paket di satu tahap zona kotor sekaligus (label belum ditempel). | — |
| **Stasiun Scan** | Halaman untuk memindahkan paket ke tahap berikutnya dengan scan label QR (kamera HP atau scanner). | — |
| **Checklist QC** | Cek mutu di titik penerimaan, dekontaminasi, pengemasan, dan steril. Gagal = paket kembali ke tahap sebelumnya. | — |
| **Scan Terima** | Unit scan label tiap paket saat diantar; serah terima selesai otomatis begitu semua paketnya discan. | — |
| **Koreksi Admin** | Perubahan status manual oleh Admin (salah scan, hilang, rusak). Wajib beralasan, tercatat permanen. | — |
| **Metode sterilisasi** | **Autoclave** (uap panas, pouch kertas-plastik), **Plasma H2O2** (suhu rendah, Tyvek), **EO** (gas, Tyvek). Default diatur Admin per alat/set; bisa diganti per paket sebelum masuk mesin. | — |
| **Mesin sterilisasi** | Mesin fisik di CSSD. Satu mesin hanya boleh punya satu siklus berjalan. | — |
| **Indikator kimia / biologi (BI)** | Kimia: tinta yang berubah warna bila kondisi steril tercapai. Biologi: uji spora, hasilnya bisa keluar belakangan. | — |
| **Recall** | Penarikan semua paket satu siklus bila indikatornya gagal. Paket di CSSD kembali ke Pengemasan; unit pemegang paket diberi notifikasi. | — |
| **FEFO** | First Expired, First Out — yang ED-nya paling dekat keluar/dipakai/dikirim balik duluan. | — |

---

## 2. Peran

| Peran | Tugas utama |
|---|---|
| **Unit / IBS** (dokter, perawat, nakes) | Menandai alat yang dipakai, membuat order (deklarasi + foto), menerima paket steril. |
| **Petugas CSSD** | Menjemput atau menerima alat kotor, mendata dan mencocokkan dengan deklarasi, memproses zona kotor & bersih, menjadwalkan mesin, sterilisasi, mengantar paket steril. |
| **Admin** | Master data (unit, alat, set, lokasi, pengguna), telusur audit, koreksi kesalahan (wajib beralasan). |

---

## 3. IBS vs Unit Lain

| | **IBS** | **Unit lain** |
|---|---|---|
| Buat order + deklarasi alat + foto bukti | Wajib | Wajib |
| Alat kotor diletakkan di | Ruang/tempat alat kotor di area bedah, sesuai lokasi yang ditulis di order (mis. OK 3, Gedung A) | Unit sendiri |
| Cara alat kotor sampai ke CSSD | **Selalu dijemput CSSD** | **Pilih:** diantar petugas unit, atau minta dijemput CSSD |
| Tempat pendataan & cek ulang | Di lokasi IBS, saat CSSD menjemput | Di CSSD (bila diantar) atau di lokasi unit (bila dijemput) |
| CITO | Bisa | Bisa |
| Pengembalian paket steril | **Diantar CSSD** | **Diantar CSSD** |

Aturan umum: **pendataan dilakukan saat serah terima alat kotor dari unit ke CSSD**, di mana pun
tempatnya. CSSD mencocokkan hasil hitung fisik dengan deklarasi dan foto unit. Selisih dicatat
pada catatan pendataan.

---

## 4. Alur Fisik + Pemetaan ke Software

Kolom **Status sistem** adalah status paket setelah langkah itu selesai.

### 4.1 Unit — dari menerima sampai kirim balik

| # | Kejadian fisik | Siapa | Aksi di sistem | Status sistem |
|---|---|---|---|---|
| U1 | Paket steril diantar CSSD dan diterima unit | Unit | **Scan Terima** tiap label (serah terima `PU-...` otomatis selesai saat semua paketnya discan), atau menu **Penerimaan** → "Diterima" | `Diterima Unit` |
| U2 | Kemasan dibuka / alat dipakai untuk tindakan. Opsional: scan sebelum bungkus + label dibuang (lihat 4.1a). | Unit | Menu **Pendataan Alat di Unit** → scan label, atau centang isi set lalu "Konfirmasi Pemakaian" | `Sedang Dipakai` |
| U3 | Alat kotor dikumpulkan. IBS: diletakkan di tempat alat kotor area bedah. | Unit | — | — |
| U4 | Unit melapor ada alat kotor | Unit | **Buat Order**: cara serah (IBS otomatis dijemput), deklarasi alat (nama set/alat + jumlah, paket dipilih otomatis — lihat 4.1a), foto bukti (wajib), jumlah box, lokasi, nama pengantar (bila diantar), CITO bila mendesak | Order: `Menunggu Dijemput CSSD` / `Menunggu Diantar ke CSSD` |
| U5 | IBS & unit yang minta jemput: menunggu CSSD datang. Unit lain yang mengantar: membawa box ke CSSD. | Unit / CSSD | — | — |

### 4.1a Label ikut terbuang — deklarasi cukup nama + jumlah

Label QR paket menempel di **bungkus steril**. Saat paket dibuka untuk tindakan, bungkus beserta
labelnya dibuang. Setelah itu alat kotor **tidak punya label lagi** dan sesama alat yang sama
(mis. tiga "Set Bedah Minor") tidak bisa dibedakan. Karena itu sistem memakai trik berikut:

1. Paket yang sudah diterima unit (`Diterima Unit`) tercatat sebagai **stok unit**. Unit dan CSSD
   sama-sama bisa memantau paket itu ada di unit mana.
2. **Opsional:** saat paket dibuka, scan labelnya di **Pendataan Alat di Unit** (status jadi
   `Sedang Dipakai`), atau centang isi set yang dipakai sebagian. Ini membuat pencatatan
   lebih tepat, tetapi tidak wajib.
3. Saat **Buat Order** (U4), unit cukup mengisi **nama set/alat + jumlah**. Di pilihan tampil
   "stok di unit: N" sebagai bantuan.
4. Sistem memilih sendiri paket unit yang dianggap ikut dikirim, dengan urutan:
   1. paket yang sudah ditandai `Sedang Dipakai`;
   2. lalu yang **tanggal kedaluwarsanya paling dekat** (FEFO — keluar duluan yang ED-nya duluan);
   3. lalu yang paling lama di unit.

   Paket yang sudah terpilih di order lain yang masih menunggu pendataan tidak diambil lagi.
5. Saat CSSD mendata (K1), paket-paket terpilih **ditutup** (`Dikirim Balik ke CSSD`) dan alatnya
   didata sebagai paket baru dengan label baru.

Jumlah yang **melebihi stok di sistem** (mis. alat yang belum pernah didata, atau order pertama
unit) tetap tercatat sebagai deklarasi; CSSD tetap membuat paket baru sesuai hitungan fisik.

Konsekuensi: paket yang ditutup belum tentu persis tray fisik yang dikirim, tetapi jumlah stok
unit per jenis alat selalu benar, dan yang ditutup duluan adalah yang paling dekat kedaluwarsa.

### 4.2 CSSD — Penjemputan & Zona Kotor

| # | Kejadian fisik | Siapa | Aksi di sistem | Status sistem |
|---|---|---|---|---|
| K0 | CSSD datang ke lokasi (IBS / unit yang minta jemput), sesuai urutan CITO dulu | CSSD | **Order Masuk** → filter "Dijemput CSSD" = daftar jemputan (CITO di atas, lokasi tampil di tiap order) | — |
| K1 | Hitung fisik isi kiriman per jenis, dicocokkan dengan deklarasi & foto unit. Untuk order dijemput, dilakukan di lokasi unit. | CSSD | **Order Masuk** → "Data Sekarang": deklarasi dan foto unit tampil sebagai pembanding; tombol "Isi dari deklarasi unit" mengisi baris awal untuk dikoreksi. "Simpan Pendataan": paket baru dibuat, **paket lama yang dideklarasikan ditutup** (`Dikirim Balik ke CSSD`), unit dapat notifikasi. | `Diterima CSSD (Kotor)`, order: `Sudah Didata` |
| K2 | Perendaman & pencucian, metodenya menurut sensitivitas bahan (washer-disinfector / manual / diusap disinfektan) | CSSD | Tombol massal **"Mulai Cuci"** | `Proses Pencucian` |
| K3 | Pengeringan (drying cabinet suhu tinggi/rendah, atau lap manual) | CSSD | Tombol massal **"Cuci Selesai"** | `Proses Pengeringan` |
| K4 | Alat siap diperiksa kebersihannya | CSSD | Tombol massal **"Pengeringan Selesai"** | `Menunggu Cek Kebersihan` |
| K5 | Cek kebersihan: pemilahan, uji visual, uji fungsi | CSSD | Stasiun Scan "Lolos Cek Kebersihan", atau checklist QC *Dekontaminasi* di detail paket | Lolos: `Bersih, Menunggu Pengemasan`. Gagal: kembali ke `Proses Pencucian` |

> Di zona kotor label belum ditempel (alat sedang dicuci), jadi perpindahan tahap dilakukan
> **massal per tahap**, bukan scan satu per satu.

### 4.3 CSSD — Zona Bersih & Sterilisasi

| # | Kejadian fisik | Siapa | Aksi di sistem | Status sistem |
|---|---|---|---|---|
| B1 | Inspeksi, pelumasan, susun set, kemas sesuai metode (Autoclave: pouch kertas-plastik; Plasma/EO: Tyvek). **Tempel label steril**: QR, metode, indikator kimia; kolom tanggal steril & ED diisi saat masuk mesin. | CSSD | **Cetak Label**, lalu Stasiun Scan "Pengemasan & Pelabelan". Metode default dari master alat/set, bisa diganti di detail paket. Checklist QC *Bersih/Packaging* opsional. | `Pengemasan & Pelabelan` |
| B2 | Paket menunggu siklus mesin berikutnya; plasma/EO menunggu sampai cukup banyak (lihat Bagian 5) | CSSD | Stasiun Scan "Antre Siklus Mesin" (atau lolos checklist QC *Bersih/Packaging*). Menu **Siklus Mesin** menampilkan jumlah antrean per metode + CITO. | `Menunggu Siklus Mesin` |
| B3 | Paket masuk mesin (Autoclave / Plasma H2O2 / EO) | CSSD | **Siklus Mesin** → "Mulai Siklus", lalu Stasiun Scan "Sterilisasi" dengan memilih siklus itu. Metode paket harus sama dengan mesin. Tanggal steril & ED dicatat di sini. | `Proses Sterilisasi` |
| B4 | Keluar mesin, menunggu cek indikator | CSSD | Stasiun Scan "Cek Label Steril". **Ditolak bila siklusnya belum diselesaikan** di menu Siklus Mesin. | `Menunggu Cek Label Steril` |
| B4b | Mesin selesai | CSSD | **Siklus Mesin** → "Mesin Selesai": isi suhu, tekanan, lama paparan, indikator kimia & biologi. **Indikator gagal → semua paket siklus itu ditarik** ke `Pengemasan` dan ordernya kembali `Sedang Diproses`; unit yang sudah memegang paket dari siklus itu dapat notifikasi "JANGAN DIPAKAI". Hasil **indikator biologi** yang baru keluar 1–2 hari kemudian dicatat belakangan lewat tombol "BI lolos / BI gagal" di Riwayat Siklus — BI gagal memicu recall yang sama, termasuk paket yang sudah di gudang/unit. Paket satu siklus bisa dicari lewat **Telusur Alat** dengan nomor `LD-...`. | Siklus: `Lolos` / `Gagal (Recall)` |
| B5 | Cek perubahan warna indikator & hasil print mesin per paket | CSSD | Stasiun Scan "Lolos Cek Steril → Gudang", atau checklist QC *Steril*. Foto dokumentasi bisa diunggah di detail paket. | Lolos: `Tersimpan di Gudang Steril`. Gagal: kemas ulang (`Pengemasan`) atau cuci ulang (`Proses Pencucian`) |

### 4.4 CSSD — Gudang & Pengantaran

| # | Kejadian fisik | Siapa | Aksi di sistem | Status sistem |
|---|---|---|---|---|
| D1 | Paket disimpan di gudang steril | CSSD | — | `Tersimpan di Gudang Steril`. Order: `Selesai Diproses (Siap Distribusi)` bila semua paket order sudah lewat zona bersih. |
| D2 | Paket di gudang melewati tanggal kedaluwarsa | CSSD | **Distribusi** → tombol sterilisasi ulang. Sistem **menolak** mengantar paket kedaluwarsa. | kembali ke `Pengemasan & Pelabelan` |
| D3 | Paket diantar CSSD ke unit (selalu diantar, tidak ada opsi diambil unit) | CSSD | **Distribusi**: pilih unit, centang paket → "Serahkan Alat". Nomor `PU-...` dibuat, unit dapat notifikasi. | `Diantar ke Unit` |
| D4 | Unit menerima paket | Unit | Kembali ke langkah **U1** | `Diterima Unit`. Order: `Selesai` bila semua paket sudah di unit. |

---

## 5. Penjadwalan Mesin Sterilisasi

Metode sterilisasi default diatur Admin di master **Katalog Alat** (per alat) dan **Set Alat** (per set; kosong = Autoclave). Petugas CSSD boleh mengganti metode per paket sebelum masuk mesin. Pedoman umumnya mengikuti **sensitivitas bahan**:

| Sensitivitas bahan | Metode | Kemasan | Kedaluwarsa | Jumlah alat di master saat ini |
|---|---|---|---|---|
| Tahan panas & tahan uap air | **Autoclave** (uap) | Pouch kertas-plastik | 6 bulan | 716 |
| Sensitif panas & tahan air | **Plasma H2O2** | Tyvek | 6 bulan | 10 |
| Sensitif panas & sensitif air | **EO (Etilen Oksida)** | Tyvek | 12 bulan | 26 |

Aturan operasional (keputusan tim CSSD):

- Satu mesin hanya boleh punya **satu siklus berjalan**. Paket hanya bisa masuk siklus dengan metode yang sama.
- **Autoclave** dijalankan rutin karena paketnya banyak.
- **Plasma dan EO tidak dijalankan untuk sedikit paket.** Paket menunggu sampai cukup banyak
  untuk satu siklus, **kecuali mendesak (CITO)**: mesin boleh dijalankan walau isinya hanya 1 paket.
- Akibatnya, **paket dalam satu order bisa selesai di waktu berbeda.** Contoh: 3 paket autoclave
  sudah di gudang, 1 paket EO masih menunggu siklus. Daftar order unit sudah menampilkan ringkasan
  campuran ini (mis. "3 Tersimpan di Gudang Steril, 1 Pengemasan & Pelabelan"), dan tiap paket
  bisa dibuka untuk melihat statusnya sendiri.

---

## 6. Diagram Status Paket (Software)

```mermaid
stateDiagram-v2
    [*] --> Diterima_Kotor: Pendataan CSSD
    state "Zona Kotor" as ZK {
        Diterima_Kotor --> Pencucian
        Pencucian --> Pengeringan
        Pengeringan --> Cek_Kebersihan
        Cek_Kebersihan --> Pencucian: gagal
    }
    Cek_Kebersihan --> Menunggu_Kemas: lolos
    state "Zona Bersih" as ZB {
        Menunggu_Kemas --> Pengemasan
        Pengemasan --> Menunggu_Siklus
        Pengemasan --> Sterilisasi: langsung masuk mesin
        Menunggu_Siklus --> Sterilisasi: masuk siklus mesin
        Sterilisasi --> Cek_Steril
        Sterilisasi --> Pengemasan: siklus gagal (recall)
        Cek_Steril --> Pengemasan: gagal (kemas ulang)
    }
    Cek_Steril --> Pencucian: gagal (cuci ulang)
    Cek_Steril --> Gudang_Steril: lolos
    Gudang_Steril --> Pengemasan: kedaluwarsa
    Gudang_Steril --> Diantar_ke_Unit: distribusi
    Diantar_ke_Unit --> Diterima_Unit: scan terima
    Diterima_Unit --> Dipakai
    Dipakai --> Diterima_Unit: batal tandai
    Dipakai --> Dikirim_Balik: pendataan CSSD (paket baru dibuat)
    Diterima_Unit --> Dikirim_Balik: dikirim balik tanpa dipakai
    Dikirim_Balik --> [*]
```

Status penutup yang hanya bisa dicapai lewat jalur khusus: **Barcode Diganti** (fitur Ganti
Barcode), **Hilang** dan **Tidak Dipakai Lagi** (Koreksi Admin, wajib beralasan).

## 7. Status Order

| Status | Kapan |
|---|---|
| Menunggu Dijemput CSSD / Menunggu Diantar ke CSSD | Order baru dibuat unit (label sesuai cara serah) |
| Sudah Didata | CSSD selesai pendataan |
| Sedang Diproses | Ada paket yang masih di zona kotor/bersih |
| Selesai Diproses (Siap Distribusi) | Semua paket sudah keluar dari zona kotor/bersih |
| Selesai | Semua paket sudah kembali di unit |
| Ada Kendala | Ada paket yang dinyatakan hilang/tidak dipakai lagi (prioritas tertinggi) |
| Dibatalkan | Hanya bisa sebelum CSSD mendata |

---

## 8. Celah Antara Alur Nyata dan Software

Semua celah di bawah ini **sudah diperbaiki** di branch `fix/alur-cssd` (dilindungi test otomatis).

1. ~~Penjemputan belum ada~~ — cara serah di order (IBS selalu dijemput), label status sesuai cara serah, filter daftar jemputan di Order Masuk.
2. ~~Paket lama tidak ditutup saat dikirim balik~~ — ditutup saat pendataan dengan status `Dikirim Balik ke CSSD`, tercatat di jejak audit.
3. ~~Order pertama unit tidak bisa dibuat~~ — deklarasi bisa dari katalog set/alat.
4. ~~Tanggal kedaluwarsa dihitung terlambat~~ — dihitung dari tanggal masuk mesin; label menampilkan metode, tanggal steril, ED.
5. ~~Metode Set selalu Autoclave~~ — metode default per set di master + ganti per paket.
6. ~~Siklus mesin & "Menunggu Siklus Mesin" belum ada~~ — menu Siklus Mesin, nomor `LD-...`, recall otomatis bila indikator gagal.
7. ~~Scan Terima belum lengkap~~ — serah terima `PU-...` dan status order ikut diperbarui.
8. ~~Pilihan "Diambil Unit" di Distribusi~~ — dihapus; nilai lama tetap terbaca untuk riwayat.
9. ~~Istilah "batch"~~ — diganti "paket" (`Package`).
10. ~~Pembersihan data menghapus jejak audit~~ — kini hanya menghapus file foto lama & notifikasi terbaca lama; order/paket/riwayat tidak pernah dihapus. Terjadwal harian (perlu cron cPanel `schedule:run`).
11. **Paket kedaluwarsa** kini tidak bisa diantar ke unit maupun ditandai dipakai. Unit melihat ED tiap paket di Pendataan Alat di Unit dan peringatan merah di dashboard; saat Buat Order, paket kedaluwarsa ikut terpilih lebih dulu untuk dikirim balik.
12. **Siklus mesin:** paket tidak bisa lolos cek steril sebelum siklusnya diselesaikan; hasil indikator biologi bisa dicatat belakangan dan memicu recall bila gagal.
13. **Ganti Barcode** kini ditolak di server untuk paket di luar zona bersih (sebelumnya hanya dicegah di tampilan).
14. **Ditemukan saat perbaikan:** MariaDB lama diam-diam memberi `ON UPDATE CURRENT_TIMESTAMP` ke kolom waktu pertama tiap tabel, sehingga "waktu kirim" order dan "waktu antar" serah terima tertimpa setiap baris diperbarui. Sudah diperbaiki; waktu antar serah terima dipulihkan otomatis. Waktu kirim order lama **tidak bisa dipulihkan** karena diketik unit.

---

## 9. Keputusan Desain

| Topik | Keputusan |
|---|---|
| Istilah | Satu label lacak = **paket**. Satu kali mesin jalan = **siklus mesin**. Nama di kode ikut diganti supaya konsisten. |
| Tempat pendataan | Selalu saat serah terima alat kotor: di lokasi unit bila dijemput, di CSSD bila diantar unit. |
| Tanggal kedaluwarsa | Dihitung dari **tanggal steril sebenarnya** (saat paket masuk mesin), bukan diasumsikan hari itu juga. |
| Metode sterilisasi | Default diambil dari master alat/set (diatur Admin). Petugas CSSD **boleh mengganti** metode per paket saat pengemasan. |
| Data siklus mesin | Mengikuti isi lembar pencatatan manual CSSD. Catatan siklus bisa dikoreksi Admin. Hasil lolos/gagal tidak bisa diubah setelah disimpan, karena hasil gagal memicu recall. |
| Pembersihan data | Jejak (order, paket, riwayat, siklus) tidak pernah dihapus. Yang dibersihkan hanya file foto (retensi 180 hari setelah order/paket ditutup) dan notifikasi terbaca (90 hari). |

## 10. Pertanyaan Terbuka [KONFIRMASI]

1. Metode sterilisasi per alat di master **belum diverifikasi** dengan praktik CSSD. Perlu dicek
   satu per satu oleh tim CSSD/Admin.
2. **Set berisi alat dengan metode berbeda** (mis. satu alat sensitif panas di dalam set
   autoclave): dipisah jadi paket sendiri, atau seluruh set ikut metode yang paling aman?
3. Isi lembar pencatatan siklus mesin yang dipakai CSSD sekarang (kolom apa saja). Form saat ini
   berisi: mesin, operator, jam mulai/selesai, suhu, tekanan, lama paparan, indikator kimia,
   indikator biologi, catatan. Kolom tambahan bisa ditambahkan setelah dicocokkan.
4. Nama mesin bawaan ("Autoclave 1", "Plasma H2O2", "Etilen Oksida (EO)") perlu disesuaikan Admin
   dengan mesin yang ada di CSSD.
