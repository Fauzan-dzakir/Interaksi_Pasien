<?php

namespace App\Support;

use App\Enums\DeliveryOrderStatus;
use App\Enums\PackageStatus;

/**
 * Satu sumber glosarium untuk halaman Panduan Penggunaan. Daftar status
 * diambil langsung dari enum supaya tidak pernah ketinggalan saat status
 * baru ditambahkan. docs/ALUR_SISTEM.md bagian 1 memuat isi yang sama —
 * ubah keduanya bersamaan.
 */
final class Glossary
{
    /** @return array<string, array<int, array{term: string, meaning: string, code?: string}>> */
    public static function groups(): array
    {
        return [
            'Kode & nomor dokumen' => [
                ['term' => 'Nomor order', 'code' => 'DO-20261203-0001', 'meaning' => 'Dibuat saat unit membuat order kiriman alat kotor ke CSSD.'],
                ['term' => 'Kode paket', 'code' => 'CSSD-7F3K9M2P', 'meaning' => 'Kode di label QR satu paket. Satu paket = satu set atau satu alat lepasan.'],
                ['term' => 'Nomor serah terima', 'code' => 'PU-20261203-0001', 'meaning' => 'Dibuat CSSD saat mengantar paket steril ke unit. Muncul di notifikasi unit dan menu Penerimaan.'],
                ['term' => 'Nomor siklus mesin', 'code' => 'LD-20261203-0001', 'meaning' => 'Satu kali mesin sterilisasi dijalankan. Dicatat di tiap paket yang ikut, dipakai saat recall.'],
            ],
            'Tempat & peran' => [
                ['term' => 'CSSD', 'meaning' => 'Central Sterile Supply Department — instalasi yang mencuci, mengemas, mensterilkan, dan mengantar alat medis.'],
                ['term' => 'IBS', 'meaning' => 'Instalasi Bedah Sentral (kamar operasi). Alat kotornya SELALU dijemput CSSD.'],
                ['term' => 'Unit', 'meaning' => 'Ruangan pemilik alat: IBS, IGD, ICU, rawat inap, poli. Unit selain IBS boleh mengantar sendiri atau minta dijemput.'],
                ['term' => 'Lokasi pengambilan', 'meaning' => 'Tempat alat kotor diletakkan di unit (mis. "Ruang alat kotor OK 3"). Daftarnya diatur Admin; unit bisa mengusulkan lokasi baru.'],
                ['term' => 'Admin', 'meaning' => 'Mengelola master data, mesin, pengguna, telusur audit, dan koreksi kesalahan.'],
            ],
            'Alat & paket' => [
                ['term' => 'Set', 'meaning' => 'Kumpulan alat dalam satu tray/kontainer dengan isi baku (mis. Set Bedah Minor). Isinya diatur Admin.'],
                ['term' => 'Alat lepasan', 'meaning' => 'Alat yang diproses sendiri, bukan bagian dari set.'],
                ['term' => 'Paket', 'meaning' => 'Satu unit fisik yang dilacak dengan satu label. Berlaku satu siklus (kotor → steril → dipakai); saat dikirim balik, alatnya didata sebagai paket baru.'],
                ['term' => 'Label steril', 'meaning' => 'Label di bungkus steril: QR kode paket, metode, indikator kimia, tanggal steril, dan ED. Ikut terbuang saat bungkus dibuka.'],
                ['term' => 'Stok unit', 'meaning' => 'Paket steril yang sedang dipegang unit (status Diterima Unit / Sedang Dipakai).'],
                ['term' => 'Sensitivitas bahan', 'meaning' => 'Ketahanan alat terhadap panas & air. Menentukan cara cuci, cara kering, dan metode sterilisasi default.'],
            ],
            'Alur kerja' => [
                ['term' => 'Order', 'meaning' => 'Tiket pengiriman alat kotor dari unit ke CSSD. Satu order = satu kali kirim (bisa beberapa box).'],
                ['term' => 'Cara serah', 'meaning' => '"Dijemput CSSD" (CSSD datang ke lokasi unit) atau "Diantar Petugas Unit" (unit membawa ke CSSD).'],
                ['term' => 'Deklarasi', 'meaning' => 'Nama set/alat + jumlah yang menurut unit ikut dikirim. Pembanding untuk hitung fisik CSSD, bukan pengganti.'],
                ['term' => 'Foto bukti', 'meaning' => 'Foto kondisi alat kotor, wajib saat membuat order. Bukti bila ada selisih jumlah atau kerusakan.'],
                ['term' => 'CITO', 'meaning' => 'Order mendesak. Wajib diisi jam dibutuhkan; CSSD mendahulukannya, termasuk menjalankan mesin Plasma/EO walau isinya sedikit.'],
                ['term' => 'Pendataan', 'meaning' => 'Hitung & cek fisik isi kiriman oleh CSSD. Hasilnya paket-paket baru yang mulai dilacak.'],
                ['term' => 'Zona kotor / bersih', 'meaning' => 'Zona kotor: terima, cuci, kering, cek kebersihan. Zona bersih: kemas, label, sterilisasi, cek steril.'],
                ['term' => 'Pemindahan massal', 'meaning' => 'Tombol di Dashboard CSSD untuk memindahkan semua paket di satu tahap zona kotor sekaligus (label belum ditempel).'],
                ['term' => 'Stasiun Scan', 'meaning' => 'Halaman untuk memindahkan paket ke tahap berikutnya dengan scan label QR (kamera HP atau scanner).'],
                ['term' => 'Checklist QC', 'meaning' => 'Daftar cek mutu di titik tertentu (penerimaan, dekontaminasi, pengemasan, steril). Gagal = paket kembali ke tahap sebelumnya.'],
                ['term' => 'Ganti barcode', 'meaning' => 'Beberapa paket bersih dirakit jadi satu paket baru (mis. alat lepasan jadi set). Paket lama ditandai "Barcode Diganti".'],
                ['term' => 'Serah terima', 'meaning' => 'Pengantaran paket steril dari CSSD ke unit, bernomor PU-....'],
                ['term' => 'Scan Terima', 'meaning' => 'Unit scan label tiap paket saat diantar. Serah terima selesai otomatis begitu semua paketnya discan.'],
                ['term' => 'Koreksi Admin', 'meaning' => 'Perubahan status manual oleh Admin (salah scan, hilang, rusak). Wajib beralasan dan tercatat permanen.'],
                ['term' => 'Jejak audit', 'meaning' => 'Catatan permanen setiap perpindahan status: dari, ke, siapa, kapan, cara input. Tidak bisa diubah atau dihapus.'],
            ],
            'Sterilisasi' => [
                ['term' => 'Autoclave', 'meaning' => 'Sterilisasi uap panas untuk alat tahan panas & air. Kemasan pouch kertas-plastik. ED 6 bulan.'],
                ['term' => 'Plasma H2O2', 'meaning' => 'Sterilisasi suhu rendah untuk alat sensitif panas. Kemasan Tyvek. ED 6 bulan. Biasanya menunggu paket cukup banyak.'],
                ['term' => 'EO (Etilen Oksida)', 'meaning' => 'Sterilisasi gas untuk alat sensitif panas & air. Kemasan Tyvek. ED 12 bulan. Biasanya menunggu paket cukup banyak.'],
                ['term' => 'Metode default', 'meaning' => 'Metode yang diatur Admin per alat/set. Petugas CSSD boleh menggantinya per paket sebelum masuk mesin.'],
                ['term' => 'Mesin sterilisasi', 'meaning' => 'Mesin fisik di CSSD (mis. Autoclave 1). Satu mesin hanya boleh punya satu siklus berjalan.'],
                ['term' => 'Siklus mesin (load)', 'meaning' => 'Satu kali mesin dijalankan, berisi beberapa paket dengan metode yang sama. Bernomor LD-....'],
                ['term' => 'Indikator kimia', 'meaning' => 'Tinta di label/kemasan yang berubah warna bila kondisi sterilisasi tercapai. Dicek tiap siklus.'],
                ['term' => 'Indikator biologi (BI)', 'meaning' => 'Uji spora untuk memastikan mesin benar-benar membunuh mikroba. Hasilnya bisa keluar belakangan (jam–hari).'],
                ['term' => 'Recall', 'meaning' => 'Penarikan semua paket satu siklus bila indikatornya gagal. Paket di CSSD kembali ke Pengemasan; unit yang memegang paketnya diberi notifikasi.'],
                ['term' => 'ED (kedaluwarsa steril)', 'meaning' => 'Batas pakai paket, dihitung dari tanggal masuk mesin. Paket lewat ED tidak bisa diantar maupun ditandai dipakai.'],
                ['term' => 'FEFO', 'meaning' => 'First Expired, First Out — yang ED-nya paling dekat keluar/dipakai/dikirim balik duluan.'],
            ],
        ];
    }

    /** @return array<string, string> nilai status paket => penjelasan */
    public static function packageStatusNotes(): array
    {
        return [
            PackageStatus::ReturnedDirty->value => 'Sudah didata CSSD, belum dicuci.',
            PackageStatus::DirtyZoneWashing->value => 'Sedang direndam/dicuci.',
            PackageStatus::DirtyZoneDrying->value => 'Sedang dikeringkan.',
            PackageStatus::CleanlinessCheckPending->value => 'Menunggu pemeriksaan kebersihan & fungsi.',
            PackageStatus::CleanPendingPack->value => 'Lolos cek kebersihan, menunggu dikemas.',
            PackageStatus::Packaging->value => 'Sedang dikemas dan diberi label.',
            PackageStatus::AwaitingCycle->value => 'Sudah dikemas, menunggu siklus mesin berikutnya.',
            PackageStatus::Sterilizing->value => 'Di dalam mesin (tercatat di siklus LD-...).',
            PackageStatus::SterileCheckPending->value => 'Keluar mesin, indikator di label dicek.',
            PackageStatus::InStorage->value => 'Steril, disimpan di gudang CSSD menunggu diantar.',
            PackageStatus::ReadyForPickup->value => 'Sedang diantar CSSD ke unit (nomor PU-...).',
            PackageStatus::PickedUp->value => 'Sudah diterima unit, belum dipakai (stok unit).',
            PackageStatus::InUse->value => 'Sudah dibuka/dipakai di unit.',
            PackageStatus::Returned->value => 'Dikirim balik ke CSSD lewat order dan didata ulang sebagai paket baru. Paket ini selesai.',
            PackageStatus::Superseded->value => 'Digabung lewat Ganti Barcode; diganti paket baru.',
            PackageStatus::Lost->value => 'Dinyatakan hilang oleh Admin.',
            PackageStatus::Retired->value => 'Rusak/tidak dipakai lagi, dinyatakan oleh Admin.',
        ];
    }

    /** @return array<string, string> nilai status order => penjelasan */
    public static function orderStatusNotes(): array
    {
        return [
            DeliveryOrderStatus::PendingCssdIntake->value => 'Order baru. Ditampilkan sebagai "Menunggu Dijemput CSSD" atau "Menunggu Diantar ke CSSD". Masih bisa dibatalkan unit.',
            DeliveryOrderStatus::IntakeRecorded->value => 'CSSD selesai mendata; rincian paket sudah bisa dilihat unit.',
            DeliveryOrderStatus::Processing->value => 'Ada paket yang masih dicuci/dikemas/disterilkan.',
            DeliveryOrderStatus::ReadyForDistribution->value => 'Semua paket sudah keluar zona kotor & bersih.',
            DeliveryOrderStatus::Completed->value => 'Semua paket sudah kembali ke unit.',
            DeliveryOrderStatus::HasIssue->value => 'Ada paket hilang/rusak — perlu tindak lanjut.',
            DeliveryOrderStatus::Cancelled->value => 'Dibatalkan unit sebelum didata CSSD.',
        ];
    }
}
