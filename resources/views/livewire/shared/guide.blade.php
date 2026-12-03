<div>
    <div class="rounded-2xl bg-linear-to-br from-teal-600 to-teal-800 px-6 py-10 text-white sm:px-10 sm:py-14">
        <h1 class="text-2xl font-bold sm:text-3xl">Panduan Penggunaan</h1>
        <p class="mt-2 max-w-xl text-sm text-teal-50 sm:text-base">
            Alur kerja, istilah, dan langkah tiap menu sesuai peran Anda — supaya tidak perlu bertanya
            manual ke tim IT untuk hal-hal dasar.
        </p>
        <div class="mt-5 flex flex-wrap gap-2 text-sm">
            <a href="#alur" class="rounded-full bg-white/15 px-3 py-1 hover:bg-white/25">Alur singkat</a>
            <a href="#istilah" class="rounded-full bg-white/15 px-3 py-1 hover:bg-white/25">Istilah &amp; status</a>
            @if (in_array('admin', $sections))
                <a href="#peran-admin" class="rounded-full bg-white/15 px-3 py-1 hover:bg-white/25">Admin</a>
            @endif
            @if (in_array('cssd', $sections))
                <a href="#peran-cssd" class="rounded-full bg-white/15 px-3 py-1 hover:bg-white/25">Petugas CSSD</a>
            @endif
            @if (in_array('unit', $sections))
                <a href="#peran-unit" class="rounded-full bg-white/15 px-3 py-1 hover:bg-white/25">Unit / IBS</a>
            @endif
        </div>
    </div>

    {{-- ================= ALUR SINGKAT ================= --}}
    <div id="alur" class="card mt-5 scroll-mt-4 p-5">
        <h2 class="text-sm font-semibold text-slate-900">Alur singkat satu putaran alat</h2>
        <ol class="mt-3 grid gap-2 text-sm text-slate-700 sm:grid-cols-2 lg:grid-cols-5">
            @foreach ([
                ['Unit', 'Buat order: nama alat + jumlah + foto. IBS selalu dijemput.'],
                ['CSSD', 'Jemput/terima alat kotor, hitung fisik → paket baru dibuat.'],
                ['CSSD', 'Cuci, keringkan, cek kebersihan (zona kotor).'],
                ['CSSD', 'Kemas, cetak & tempel label, antre mesin.'],
                ['CSSD', 'Masuk siklus mesin → tanggal steril & ED tercatat.'],
                ['CSSD', 'Mesin selesai: isi hasil indikator. Gagal = recall.'],
                ['CSSD', 'Cek label steril → simpan di gudang steril.'],
                ['CSSD', 'Distribusi: antar ke unit (nomor PU-...).'],
                ['Unit', 'Scan Terima tiap paket saat tiba.'],
                ['Unit', 'Pakai (opsional scan pemakaian) → kirim balik lewat order baru.'],
            ] as $i => [$who, $what])
                <li class="flex gap-3 rounded-lg bg-slate-50 p-3 ring-1 ring-slate-200">
                    <span class="flex h-6 w-6 shrink-0 items-center justify-center rounded-full bg-teal-600 text-xs font-semibold text-white">{{ $i + 1 }}</span>
                    <span><span class="block text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $who }}</span>{{ $what }}</span>
                </li>
            @endforeach
        </ol>
    </div>

    {{-- ================= ISTILAH ================= --}}
    <div id="istilah" class="card mt-5 scroll-mt-4 p-5" x-data="{ q: '' }">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h2 class="text-sm font-semibold text-slate-900">Istilah &amp; status</h2>
            <input x-model="q" type="search" placeholder="Cari istilah, mis. ED, recall, PU-…" class="field-input sm:max-w-xs">
        </div>

        @foreach ($glossary as $group => $terms)
            <div class="mt-5" x-show="!q || $el.textContent.toLowerCase().includes(q.toLowerCase())">
                <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">{{ $group }}</h3>
                <dl class="divide-y divide-slate-100 rounded-lg ring-1 ring-slate-200">
                    @foreach ($terms as $t)
                        <div class="grid gap-1 px-4 py-2.5 sm:grid-cols-[14rem_1fr]"
                             x-show="!q || $el.textContent.toLowerCase().includes(q.toLowerCase())">
                            <dt class="text-sm font-medium text-slate-900">
                                {{ $t['term'] }}
                                @isset($t['code'])
                                    <span class="block font-mono text-xs font-normal text-slate-500">{{ $t['code'] }}</span>
                                @endisset
                            </dt>
                            <dd class="text-sm text-slate-700">{{ $t['meaning'] }}</dd>
                        </div>
                    @endforeach
                </dl>
            </div>
        @endforeach

        <div class="mt-5" x-show="!q || $el.textContent.toLowerCase().includes(q.toLowerCase())">
            <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Status paket (urut alur)</h3>
            <dl class="divide-y divide-slate-100 rounded-lg ring-1 ring-slate-200">
                @foreach ($packageStatuses as $row)
                    <div class="grid items-center gap-1 px-4 py-2 sm:grid-cols-[14rem_1fr]"
                         x-show="!q || $el.textContent.toLowerCase().includes(q.toLowerCase())">
                        <dt><x-state-pill :state="$row['status']" /></dt>
                        <dd class="text-sm text-slate-700">{{ $row['note'] }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>

        <div class="mt-5" x-show="!q || $el.textContent.toLowerCase().includes(q.toLowerCase())">
            <h3 class="mb-2 text-xs font-semibold uppercase tracking-wide text-slate-500">Status order</h3>
            <dl class="divide-y divide-slate-100 rounded-lg ring-1 ring-slate-200">
                @foreach ($orderStatuses as $row)
                    <div class="grid items-center gap-1 px-4 py-2 sm:grid-cols-[14rem_1fr]"
                         x-show="!q || $el.textContent.toLowerCase().includes(q.toLowerCase())">
                        <dt><x-state-pill :state="$row['status']" /></dt>
                        <dd class="text-sm text-slate-700">{{ $row['note'] }}</dd>
                    </div>
                @endforeach
            </dl>
        </div>
    </div>

    {{-- ================= ADMIN ================= --}}
    @if (in_array('admin', $sections))
        <h2 id="peran-admin" class="mb-1 mt-10 scroll-mt-4 text-lg font-semibold text-slate-900">Untuk Admin</h2>
        <p class="text-sm text-slate-500">Admin juga bisa membaca panduan Petugas CSSD dan Unit di bawah, untuk melatih staf.</p>

        <x-guide-topic id="admin-master" icon="🗂️" title="1. Master Data: Unit & Katalog Alat">
            <p>Data master <strong>tidak pernah dihapus</strong>, hanya dinonaktifkan, supaya riwayat lama tetap terbaca saat audit.</p>
            <p>Di <strong>Katalog Alat</strong> isi untuk tiap alat:</p>
            <ul>
                <li><strong>Sensitivitas bahan</strong> — menentukan cara cuci & kering.</li>
                <li><strong>Metode sterilisasi default</strong> — Autoclave, Plasma H2O2, atau EO. ED dihitung dari metode ini (Autoclave & Plasma 6 bulan, EO 12 bulan).</li>
            </ul>
        </x-guide-topic>

        <x-guide-topic id="admin-set" icon="🧰" title="2. Set Alat">
            <p>Atur isi tiap set (alat + jumlah). Susunan ini dipakai untuk checklist kelengkapan saat CSSD mendata dan saat unit menandai pemakaian sebagian isi set.</p>
            <p>Isi juga <strong>Metode Sterilisasi Default</strong> set. Kosong = Autoclave. Untuk set yang berisi alat tidak tahan panas, pilih Plasma/EO.</p>
        </x-guide-topic>

        <x-guide-topic id="admin-location" icon="📍" title="3. Lokasi Pengambilan">
            <p>Daftar tempat alat kotor diletakkan di tiap unit (mis. "Ruang alat kotor OK 3"). Dipakai saat unit membuat order dan saat CSSD menjemput.</p>
            <p>Kalau unit mengetik lokasi baru di form order, lokasi itu masuk sebagai <strong>permintaan</strong> di halaman ini. Setujui supaya muncul di pilihan berikutnya, atau tolak bila duplikat.</p>
        </x-guide-topic>

        <x-guide-topic id="admin-machine" icon="♨️" title="4. Mesin & Siklus">
            <ul>
                <li>Sesuaikan daftar mesin dengan mesin asli CSSD: tambah mesin (nama + metode), nonaktifkan yang rusak/tidak dipakai.</li>
                <li>Riwayat siklus bisa dibuka; tombol <strong>Koreksi</strong> untuk membetulkan catatan siklus. Koreksi ditandai nama & waktu.</li>
                <li>Hasil lolos/gagal siklus <strong>tidak bisa diubah</strong> setelah disimpan, karena hasil gagal memicu recall.</li>
            </ul>
        </x-guide-topic>

        <x-guide-topic id="admin-user" icon="👤" title="5. Pengguna">
            <p>Tidak ada pendaftaran mandiri — semua akun dibuat Admin. Akun unit wajib dikaitkan ke unitnya. Password awal wajib diganti pengguna setelah login pertama.</p>
        </x-guide-topic>

        <x-guide-topic id="admin-audit" icon="🔍" title="6. Telusur Alat">
            <p>Cari berdasarkan kode paket (<span class="font-mono">CSSD-...</span>), nama alat/set, nomor order (<span class="font-mono">DO-...</span>), atau nomor siklus (<span class="font-mono">LD-...</span>). Bisa difilter per unit, zona, status, dan tanggal.</p>
            <p>Mencari nomor siklus menampilkan semua paket di siklus itu — dipakai saat recall.</p>
        </x-guide-topic>

        <x-guide-topic id="admin-override" icon="🛠️" title="7. Koreksi Admin">
            <p>Ada di halaman detail paket. Hanya untuk membetulkan salah scan atau menandai paket <strong>hilang / tidak dipakai lagi</strong> — bukan jalur kerja normal.</p>
            <p>Alasan wajib diisi dan tercatat permanen. Paket hilang/rusak membuat unit asal mendapat notifikasi dan status ordernya menjadi "Ada Kendala".</p>
        </x-guide-topic>

        <x-guide-topic id="admin-data" icon="🧹" title="8. Data & pembersihan otomatis">
            <p>Order, paket, riwayat, dan siklus mesin <strong>tidak pernah dihapus</strong>. Setiap malam sistem hanya menghapus file foto dari order/paket yang sudah ditutup lebih dari 180 hari dan notifikasi terbaca lebih dari 90 hari. Penghapusan foto dicatat di riwayat order/paketnya.</p>
        </x-guide-topic>
    @endif

    {{-- ================= CSSD ================= --}}
    @if (in_array('cssd', $sections))
        <h2 id="peran-cssd" class="mb-1 mt-10 scroll-mt-4 text-lg font-semibold text-slate-900">Untuk Petugas CSSD</h2>
        <p class="text-sm text-slate-500">Urutan topik mengikuti urutan kerja dari alat kotor sampai diantar.</p>

        <x-guide-topic id="cssd-orders" icon="📦" title="1. Order Masuk & Penjemputan">
            <ul>
                <li>Order <strong>CITO</strong> (merah) didahulukan.</li>
                <li>Filter <strong>"Dijemput CSSD"</strong> = daftar jemputan hari ini. Lokasi tertulis di tiap order. Order IBS selalu dijemput.</li>
                <li>Order "Diantar Petugas Unit" didata saat pengantarnya tiba di CSSD.</li>
            </ul>
        </x-guide-topic>

        <x-guide-topic id="cssd-intake" icon="🧮" title="2. Pendataan">
            <ol>
                <li>Buka order → <strong>"Data Sekarang"</strong>.</li>
                <li>Klik <strong>"Isi dari deklarasi unit"</strong> untuk mengisi baris awal, lalu <strong>koreksi sesuai hitung fisik</strong>. Lihat juga foto bukti unit.</li>
                <li>Tiap baris: Per Set (centang isi set yang lengkap) atau Per Barang, plus jumlah. Jumlah N = N paket.</li>
                <li><strong>"Simpan Pendataan"</strong>: paket baru dibuat, paket lama unit ditutup ("Dikirim Balik ke CSSD"), unit dapat notifikasi.</li>
            </ol>
        </x-guide-topic>

        <x-guide-topic id="cssd-dashboard" icon="📊" title="3. Zona kotor: pemindahan massal">
            <p>Di zona kotor label belum ditempel, jadi paket dipindah <strong>per tahap sekaligus</strong>. Di Dashboard CSSD, kartu "Rincian per Tahap" punya tombol "Mulai Cuci", "Cuci Selesai", "Pengeringan Selesai" untuk semua order. Tombol yang sama ada di halaman order untuk memproses satu order terpisah (mis. CITO).</p>
        </x-guide-topic>

        <x-guide-topic id="cssd-labels" icon="🖨️" title="4. Cetak Label">
            <p>Menu <strong>Cetak Label</strong>: filter per order atau cari kode, lalu cetak. Label berisi QR, kode, nama alat, unit, metode, serta kolom tanggal steril & ED (terisi otomatis kalau paket sudah masuk mesin; kalau belum, tulis tangan saat masuk mesin). Tempel saat pengemasan.</p>
        </x-guide-topic>

        <x-guide-topic id="cssd-scan" icon="📷" title="5. Stasiun Scan">
            <p>Pilih tahap di dropdown, lalu scan label (kamera HP lewat "Buka Kamera", atau scanner yang otomatis mengetik + Enter). Scan di tahap yang salah urutan <strong>ditolak</strong> — itu disengaja.</p>
            <ul>
                @foreach ($stations as $station)
                    <li><strong>{{ $station->label() }}</strong> — {{ $station->description() }}</li>
                @endforeach
            </ul>
        </x-guide-topic>

        <x-guide-topic id="cssd-cycle" icon="♨️" title="6. Siklus Mesin Sterilisasi">
            <ol>
                <li>Paket yang sudah dikemas berstatus <strong>Menunggu Siklus Mesin</strong>. Kartu antrean di menu <strong>Siklus Mesin</strong> menunjukkan jumlahnya per metode (dan yang CITO). Plasma/EO boleh ditunggu sampai cukup banyak, kecuali CITO.</li>
                <li>Klik <strong>"Mulai Siklus"</strong> untuk satu mesin.</li>
                <li>Di Stasiun Scan tahap <strong>Sterilisasi</strong>, pilih siklus itu lalu scan paketnya. Metode paket harus sama dengan mesin. Tanggal steril & ED tercatat di sini.</li>
                <li>Mesin selesai → <strong>"Mesin Selesai"</strong>: isi suhu, tekanan, lama paparan, indikator kimia, dan indikator biologi bila sudah ada.</li>
                <li>Baru setelah itu paket bisa discan <strong>Cek Label Steril</strong>.</li>
                <li>Hasil indikator biologi yang keluar belakangan dicatat lewat tombol <strong>"BI lolos / BI gagal"</strong> di Riwayat Siklus.</li>
            </ol>
            <p class="rounded-lg bg-red-50 p-3 text-red-800 ring-1 ring-red-200">Indikator <strong>gagal</strong> = <strong>recall</strong>: semua paket siklus itu kembali ke Pengemasan (termasuk yang sudah di gudang), dan unit yang terlanjur memegangnya mendapat notifikasi "JANGAN DIPAKAI".</p>
            <p>Metode paket bisa diganti di halaman detail paket <strong>sebelum</strong> masuk mesin (mis. set berisi alat tidak tahan panas).</p>
        </x-guide-topic>

        <x-guide-topic id="cssd-qc" icon="✅" title="7. Checklist QC">
            <p>Buka detail paket (klik kodenya di mana pun). Bila statusnya di titik cek (Penerimaan, Dekontaminasi, Bersih/Packaging, Steril), checklist muncul di atas. Item "tidak sesuai" mengembalikan paket ke tahap sebelumnya, wajib diberi catatan, dan unit asal dapat notifikasi.</p>
        </x-guide-topic>

        <x-guide-topic id="cssd-replace" icon="🔄" title="8. Ganti Barcode">
            <p>Untuk merakit beberapa paket bersih jadi satu paket baru (mis. alat lepasan jadi satu set). Hanya untuk paket yang sudah lolos cek kebersihan dan belum dikemas. Barcode lama ditandai "Barcode Diganti" dan tetap tertaut di riwayat.</p>
        </x-guide-topic>

        <x-guide-topic id="cssd-distribution" icon="🚚" title="9. Distribusi">
            <ol>
                <li>Pilih unit tujuan, centang paket steril, klik <strong>"Serahkan Alat"</strong> → nomor <span class="font-mono">PU-...</span> dibuat, unit dapat notifikasi.</li>
                <li>Antar ke unit. Unit scan label tiap paket; serah terima selesai otomatis.</li>
            </ol>
            <p>Paket <strong>kedaluwarsa</strong> tidak bisa diantar — tampil terpisah dengan tombol sterilisasi ulang. Nomor PU lama bisa dicari di Riwayat Distribusi.</p>
        </x-guide-topic>

        <x-guide-topic id="cssd-audit" icon="🔍" title="10. Telusur Alat">
            <p>Cari kode paket, nama alat, nomor order, atau nomor siklus <span class="font-mono">LD-...</span> untuk melihat posisi dan riwayat lengkap paket.</p>
        </x-guide-topic>
    @endif

    {{-- ================= UNIT / IBS ================= --}}
    @if (in_array('unit', $sections))
        <h2 id="peran-unit" class="mb-1 mt-10 scroll-mt-4 text-lg font-semibold text-slate-900">Untuk Unit / IBS (Dokter, Perawat, Nakes)</h2>
        <p class="text-sm text-slate-500">Urutan topik mengikuti urutan kerja di unit.</p>

        <x-guide-topic id="unit-dashboard" icon="🏠" title="1. Dashboard">
            <p>Ringkasan posisi alat unit Anda per zona dan order yang masih berjalan. Banner <strong>hijau</strong> = ada alat steril sedang diantar (buka Penerimaan). Banner <strong>merah</strong> = ada paket di unit yang sudah kedaluwarsa — jangan dipakai, kirim balik ke CSSD.</p>
        </x-guide-topic>

        <x-guide-topic id="unit-pickup" icon="📥" title="2. Penerimaan (Scan Terima)">
            <ol>
                <li>Notifikasi "Alat steril dikirim ke unit" (nomor <span class="font-mono">PU-...</span>) muncul saat CSSD berangkat mengantar.</li>
                <li>Saat alat tiba, buka <strong>Penerimaan</strong> dan <strong>scan label tiap paket</strong>. Atau klik "Diterima" untuk satu serah terima sekaligus.</li>
                <li>Paket masuk stok unit dengan status "Diterima Unit".</li>
            </ol>
        </x-guide-topic>

        <x-guide-topic id="unit-inventory" icon="📋" title="3. Pendataan Alat di Unit (opsional)">
            <p>Daftar paket steril di unit Anda, lengkap dengan <strong>ED</strong> (merah = kedaluwarsa, kuning = ≤30 hari).</p>
            <p>Menandai pemakaian <strong>tidak wajib</strong>, tapi disarankan saat bungkus dibuka — selagi labelnya masih ada:</p>
            <ul>
                <li>Scan label → paket "Sedang Dipakai". Untuk set, scan = seluruh isi set dipakai.</li>
                <li>Set dipakai sebagian: centang isi yang dipakai → <strong>"Konfirmasi Pemakaian"</strong>.</li>
                <li>Paket kedaluwarsa tidak bisa ditandai dipakai.</li>
            </ul>
        </x-guide-topic>

        <x-guide-topic id="unit-order" icon="📝" title="4. Buat Order (kirim alat kotor ke CSSD)">
            <ol>
                <li><strong>Cara serah</strong>: IBS otomatis "Dijemput CSSD". Unit lain pilih "Diantar Petugas Unit" (isi nama pengantar) atau "Dijemput CSSD".</li>
                <li><strong>Deklarasi</strong>: pilih nama set/alat dan isi jumlahnya. "Stok di unit" tampil sebagai bantuan. Tidak perlu memilih paket satu per satu — labelnya sudah terbuang.</li>
                <li>Isi jam kirim/siap dijemput, jumlah box, lokasi alat kotor, dan <strong>minimal 1 foto</strong> kondisi alat.</li>
                <li>Mendesak? Centang <strong>CITO</strong> dan isi jam dibutuhkan (hari ini atau besok, otomatis).</li>
                <li>Kirim. Bila dijemput, letakkan alat di lokasi yang dipilih.</li>
            </ol>
            <p>Sistem otomatis mengurangi stok unit Anda: yang sudah ditandai dipakai dulu, lalu yang ED-nya paling dekat. Paket-paket itu ditutup saat CSSD selesai mendata.</p>
        </x-guide-topic>

        <x-guide-topic id="unit-orders" icon="📄" title="5. Order Saya">
            <p>Pantau status order (lihat daftar Status order di atas). Rincian paket muncul setelah CSSD mendata. Order masih bisa <strong>dibatalkan</strong> (dengan alasan) selama belum didata CSSD.</p>
        </x-guide-topic>

        <x-guide-topic id="unit-notif" icon="🔔" title="6. Notifikasi">
            <ul>
                <li><strong>Pendataan CSSD selesai</strong> — rincian order sudah bisa dilihat.</li>
                <li><strong>Alat steril dikirim ke unit</strong> — siapkan Scan Terima.</li>
                <li><strong>Alat hilang / rusak / gagal uji</strong> — paket dari order Anda perlu perhatian.</li>
                <li><strong>JANGAN DIPAKAI — siklus sterilisasi gagal</strong> — pisahkan paket itu dan kirim balik ke CSSD.</li>
            </ul>
        </x-guide-topic>
    @endif
</div>
