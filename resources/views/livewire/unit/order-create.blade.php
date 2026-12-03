<div>
    <x-page-header title="Buat Order Pengiriman"
                   :subtitle="'Kirim alat kotor dari ' . auth()->user()->unit->name . ' ke CSSD.'">
        <x-slot:actions>
            <a href="{{ route('unit.orders') }}" wire:navigate class="btn-secondary">Kembali</a>
        </x-slot:actions>
    </x-page-header>

    <div class="grid gap-5 lg:grid-cols-3">
        <div class="card p-6 lg:col-span-2">
            <form wire:submit="save" class="space-y-4">
                {{-- Cara serah alat kotor — IBS selalu dijemput CSSD (lihat docs/ALUR_SISTEM.md bagian 3). --}}
                <div>
                    <span class="field-label">Cara Serah Alat Kotor</span>
                    @if ($isIbs)
                        <div class="rounded-lg bg-slate-50 p-3 text-sm text-slate-700 ring-1 ring-slate-200">
                            <strong>Dijemput CSSD.</strong> Letakkan alat kotor di tempat alat kotor area bedah,
                            sesuai lokasi yang Anda pilih di bawah. Tim CSSD datang, lalu mendata dan mencocokkan
                            dengan deklarasi &amp; foto Anda di lokasi.
                        </div>
                    @else
                        <div class="grid gap-2 sm:grid-cols-2">
                            @foreach ($handoverOptions as $value => $label)
                                <label @class([
                                    'flex cursor-pointer items-center gap-2 rounded-lg border p-3 text-sm',
                                    'border-teal-500 bg-teal-50 text-teal-900' => $handover_method === $value,
                                    'border-slate-200 text-slate-700' => $handover_method !== $value,
                                ])>
                                    <input type="radio" wire:model.live="handover_method" value="{{ $value }}" class="text-teal-600">
                                    {{ $label }}
                                </label>
                            @endforeach
                        </div>
                        <p class="mt-1 text-xs text-slate-500">
                            {{ $isPickup
                                ? 'Tim CSSD datang ke lokasi yang Anda pilih dan mendata alat di sana.'
                                : 'Petugas unit membawa alat ke CSSD; CSSD mendata saat menerima.' }}
                        </p>
                    @endif
                    @error('handover_method') <p class="field-error">{{ $message }}</p> @enderror
                </div>

                {{--
                    Deklarasi isi kiriman — pembanding untuk hitung fisik CSSD, bukan pengganti.
                    Dua sumber: paket yang sudah ditandai dipakai, dan/atau alat dari katalog
                    (untuk alat yang belum punya paket di sistem, mis. order pertama unit).
                --}}
                <div class="rounded-lg border border-slate-200">
                    <div class="border-b border-slate-200 bg-slate-50 px-4 py-3">
                        <h3 class="text-sm font-semibold text-slate-900">Deklarasi Alat yang Dikirim</h3>
                        <p class="mt-0.5 text-xs text-slate-500">
                            Wajib diisi minimal satu. CSSD tetap menghitung fisiknya sendiri dan mencocokkannya dengan daftar ini.
                        </p>
                    </div>

                    @error('declaredLines') <p class="field-error px-4 pt-3">{{ $message }}</p> @enderror

                    <div class="space-y-2 p-4">
                        <p class="text-xs font-semibold text-slate-600">Paket yang sudah ditandai dipakai</p>
                        @if ($heldPackages->isEmpty())
                            <p class="text-xs text-slate-400">
                                Tidak ada. Tandai pemakaian di
                                <a href="{{ route('unit.inventory') }}" wire:navigate class="text-teal-700 hover:underline">Pendataan Alat di Unit</a>,
                                atau pakai katalog di bawah.
                            </p>
                        @else
                            @foreach ($declaredLines as $index => $line)
                                <div wire:key="declare-line-{{ $index }}" class="flex items-center gap-2">
                                    <div class="flex-1" wire:ignore x-data="{
                                        init() {
                                            let ts = new TomSelect(this.$refs.select, { create: false, placeholder: '— Pilih paket —' });
                                            ts.on('change', (val) => { $wire.set('declaredLines.{{ $index }}.package_id', val); });
                                        }
                                    }">
                                        <select x-ref="select" class="field-input">
                                            <option value="">— Pilih paket —</option>
                                            @foreach ($heldPackages as $package)
                                                <option value="{{ $package->id }}">{{ $package->public_code }} — {{ $package->displayName() }}</option>
                                            @endforeach
                                        </select>
                                    </div>
                                    @if (count($declaredLines) > 1)
                                        <button type="button" wire:click="removeDeclaredLine({{ $index }})"
                                                class="shrink-0 rounded-md p-1.5 text-slate-400 transition hover:bg-red-50 hover:text-red-600" title="Hapus baris">&times;</button>
                                    @endif
                                </div>
                            @endforeach
                            <button type="button" wire:click="addDeclaredLine" class="btn-secondary w-full !py-1.5 text-sm">+ Tambah Paket</button>
                        @endif
                    </div>

                    <div class="space-y-2 border-t border-slate-200 p-4">
                        <p class="text-xs font-semibold text-slate-600">Alat dari katalog (belum punya paket di sistem)</p>
                        @foreach ($catalogLines as $index => $row)
                            <div wire:key="catalog-line-{{ $index }}-{{ $row['package_type'] }}" class="flex flex-wrap items-start gap-2">
                                <select wire:model.live="catalogLines.{{ $index }}.package_type" class="field-input !w-auto">
                                    <option value="set">Set</option>
                                    <option value="individual">Alat lepasan</option>
                                </select>
                                <div class="min-w-48 flex-1">
                                    @if ($row['package_type'] === 'set')
                                        <select wire:model="catalogLines.{{ $index }}.instrument_set_id" class="field-input">
                                            <option value="">— Pilih set —</option>
                                            @foreach ($setOptions as $set)
                                                <option value="{{ $set->id }}">{{ $set->name }}</option>
                                            @endforeach
                                        </select>
                                        @error("catalogLines.{$index}.instrument_set_id") <p class="field-error">{{ $message }}</p> @enderror
                                    @else
                                        <select wire:model="catalogLines.{{ $index }}.item_id" class="field-input">
                                            <option value="">— Pilih alat —</option>
                                            @foreach ($itemOptions as $item)
                                                <option value="{{ $item->id }}">{{ $item->name }} ({{ $item->code }})</option>
                                            @endforeach
                                        </select>
                                        @error("catalogLines.{$index}.item_id") <p class="field-error">{{ $message }}</p> @enderror
                                    @endif
                                </div>
                                <input wire:model="catalogLines.{{ $index }}.quantity" type="number" min="1" max="99" class="field-input !w-20" title="Jumlah">
                                <button type="button" wire:click="removeCatalogLine({{ $index }})"
                                        class="shrink-0 rounded-md p-1.5 text-slate-400 transition hover:bg-red-50 hover:text-red-600" title="Hapus baris">&times;</button>
                            </div>
                        @endforeach
                        <button type="button" wire:click="addCatalogLine" class="btn-secondary w-full !py-1.5 text-sm">+ Tambah dari Katalog</button>
                    </div>
                </div>

                @unless ($isPickup)
                    <div>
                        <label class="field-label" for="courier">Nama Petugas yang Mengantar</label>
                        <input wire:model="courier_name" id="courier" type="text" class="field-input">
                        @error('courier_name') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                @endunless

                <div class="grid gap-4 sm:grid-cols-2">
                    <div>
                        <label class="field-label" for="sent-at">{{ $isPickup ? 'Siap Dijemput Sejak' : 'Tanggal & Jam Kirim' }}</label>
                        <input wire:model="sent_at" id="sent-at" type="datetime-local" class="field-input">
                        @error('sent_at') <p class="field-error">{{ $message }}</p> @enderror
                    </div>

                    <div>
                        <label class="field-label" for="box-count">Jumlah Box / Kontainer</label>
                        <input wire:model="box_count" id="box-count" type="number" min="1" max="99" class="field-input">
                        @error('box_count') <p class="field-error">{{ $message }}</p> @enderror
                    </div>
                </div>

                <div>
                    <label class="field-label" for="pickup-location">
                        {{ $isPickup ? 'Lokasi Penjemputan (wajib, spesifik: ruang/OK berapa, gedung apa)' : 'Ruangan / Lokasi Asal (opsional)' }}
                    </label>
                    <select wire:model.live="pickup_location_id" id="pickup-location" class="field-input">
                        <option value="">— Pilih lokasi —</option>
                        @foreach ($locationOptions as $loc)
                            <option value="{{ $loc->id }}">{{ $loc->name }}</option>
                        @endforeach
                        <option value="other">Lokasi lain (belum ada di daftar)</option>
                    </select>
                    @error('pickup_location_id') <p class="field-error">{{ $message }}</p> @enderror

                    @if ($pickup_location_id === 'other')
                        <input wire:model="new_location_name" type="text" class="field-input mt-2"
                               placeholder="Tulis nama lokasi — akan diajukan ke Admin untuk ditambahkan ke daftar">
                        @error('new_location_name') <p class="field-error">{{ $message }}</p> @enderror
                    @endif
                </div>

                <div class="rounded-lg border border-red-200 bg-red-50 p-4">
                    <div class="flex items-start gap-3">
                        <div class="flex h-5 items-center">
                            <input wire:model.live="is_cito" id="is_cito" type="checkbox" class="h-4 w-4 rounded border-red-300 text-red-600 focus:ring-red-600">
                        </div>
                        <div class="flex-1">
                            <label for="is_cito" class="text-sm font-medium text-red-900">Urgensi Pasien CITO (Prioritas Tinggi)</label>
                            <p class="text-xs text-red-700 mt-1">Tandai order ini jika alat dibutuhkan segera untuk operasi CITO agar didahulukan dalam proses pencucian/sterilisasi CSSD.</p>
                        </div>
                    </div>

                    @if ($is_cito)
                        <div class="mt-4 pl-7">
                            <label class="field-label !text-red-900" for="needed-at">Dibutuhkan Pada Jam Berapa</label>
                            <input wire:model="needed_at" id="needed-at" type="time" class="field-input border-red-300 focus:border-red-500 focus:ring-red-500">
                            <p class="mt-1 text-xs text-red-700">
                                Sistem otomatis memakai hari ini kalau jamnya belum lewat, atau besok kalau sudah lewat —
                                jadi selalu dalam 24 jam ke depan dari sekarang.
                            </p>
                            @error('needed_at') <p class="field-error">{{ $message }}</p> @enderror
                        </div>
                    @endif
                </div>

                <div>
                    <label class="field-label" for="notes">Catatan untuk CSSD</label>
                    <textarea wire:model="notes" id="notes" rows="3" class="field-input"
                              placeholder="Opsional — mis. alat rusak, perlu prioritas, dll."></textarea>
                    @error('notes') <p class="field-error">{{ $message }}</p> @enderror
                </div>

                <div>
                    <label class="field-label" for="photos">Foto Kondisi Alat</label>
                    <input wire:model="photos" id="photos" type="file" multiple accept="image/*" class="field-input">
                    <p class="mt-1 text-xs text-slate-500">Wajib — minimal 1 foto sebagai bukti kondisi alat saat dikirim.</p>
                    <div wire:loading wire:target="photos" class="text-xs text-slate-500 mt-1">Mengunggah...</div>
                    @error('photos') <p class="field-error">{{ $message }}</p> @enderror
                    @error('photos.*') <p class="field-error">{{ $message }}</p> @enderror

                    @if ($photos)
                        <div class="mt-3 flex flex-wrap gap-2">
                            @foreach ($photos as $index => $photo)
                                <div wire:key="photo-{{ $index }}" class="group relative h-16 w-16">
                                    <img src="{{ $photo->temporaryUrl() }}" class="h-16 w-16 rounded-md border border-slate-200 object-cover">
                                    <button type="button" wire:click="removePhoto({{ $index }})"
                                            wire:confirm="Hapus foto ini?"
                                            class="absolute -right-1.5 -top-1.5 flex h-5 w-5 items-center justify-center rounded-full bg-red-600 text-xs font-bold text-white shadow hover:bg-red-700"
                                            title="Hapus foto ini">
                                        &times;
                                    </button>
                                </div>
                            @endforeach
                        </div>
                    @endif
                </div>

                <div class="flex justify-end gap-2 border-t border-slate-200 pt-4">
                    <a href="{{ route('unit.orders') }}" wire:navigate class="btn-secondary">Batal</a>
                    <button type="submit" class="btn-primary" wire:loading.attr="disabled">
                        <span wire:loading.remove wire:target="save">Kirim Order</span>
                        <span wire:loading wire:target="save">Menyimpan…</span>
                    </button>
                </div>
            </form>
        </div>

        <div class="card h-fit border-sky-200 bg-sky-50/50 p-5">
            <h2 class="text-sm font-semibold text-sky-900">Kenapa wajib deklarasi &amp; foto?</h2>
            <p class="mt-2 text-sm text-sky-800">
                Deklarasi dan foto adalah <strong>bukti dari sisi unit</strong>. Hitung fisik resmi tetap
                dilakukan petugas CSSD saat serah terima — selisih antara deklarasi, foto, dan jumlah
                yang benar-benar diterima langsung ketahuan.
            </p>
            <p class="mt-3 text-sm text-sky-800">
                Setelah CSSD menyimpan pendataan, Anda menerima notifikasi dan rincian paket
                terbuka di halaman order ini. Paket lama yang Anda deklarasikan otomatis ditutup
                ("Dikirim Balik ke CSSD").
            </p>
        </div>
    </div>

    {{--
        Alat yang sudah ditandai dipakai (lewat menu "Pendataan Alat di Unit") — ini
        alat kotor yang akan ikut dikirim balik lewat order ini. TAMPILAN SAJA, tidak
        bisa diubah dari sini — untuk menandai alat mana yang dipakai, buka menu
        "Pendataan Alat di Unit".
    --}}
    <div class="card mt-5">
        <div class="flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 px-5 py-4">
            <div>
                <h2 class="text-sm font-semibold text-slate-900">Alat Kotor (Sudah Dipakai)</h2>
                <p class="mt-0.5 text-xs text-slate-500">
                    Paket yang sudah ditandai dipakai — bisa dipilih di "Deklarasi Alat yang Dikirim" di atas.
                </p>
            </div>
            <a href="{{ route('unit.inventory') }}" wire:navigate class="btn-secondary !px-3 !py-1.5 shrink-0">
                Kelola di Pendataan Alat
            </a>
        </div>

        @if ($heldPackages->isEmpty())
            <div class="px-5 py-8 text-center text-sm text-slate-400">
                Belum ada alat yang ditandai dipakai. Buka menu
                <a href="{{ route('unit.inventory') }}" wire:navigate class="text-teal-700 hover:underline">Pendataan Alat di Unit</a>
                untuk menandainya.
            </div>
        @else
            <div class="divide-y divide-slate-100">
                @foreach ($heldPackages as $package)
                    <div wire:key="held-{{ $package->id }}" class="px-5 py-4">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <span class="font-mono text-xs text-slate-500">{{ $package->public_code }}</span>
                                <div class="font-medium text-slate-900">{{ $package->displayName() }}</div>
                            </div>
                            <x-state-pill :state="$package->status" />
                        </div>

                        @if ($package->package_type === \App\Enums\PackageType::Set && $package->instrumentSet)
                            <div class="mt-3 rounded-lg border border-slate-200 bg-slate-50/50 p-3">
                                <p class="mb-2 text-xs font-semibold text-slate-500">Isi set yang ditandai dipakai</p>
                                <div class="space-y-1">
                                    @foreach ($package->instrumentSet->items as $setItem)
                                        @php
                                            $mark = $package->usageMarks->firstWhere('item_id', $setItem->id);
                                            $isUsed = $mark?->is_used ?? false;
                                        @endphp
                                        <div class="flex items-center gap-2 text-sm text-slate-700">
                                            <span @class([
                                                'text-emerald-600' => $isUsed,
                                                'text-slate-300' => ! $isUsed,
                                            ])>{{ $isUsed ? '✓' : '—' }}</span>
                                            {{ $setItem->name }}
                                            <span class="text-xs text-slate-400">({{ $setItem->pivot->quantity }}x)</span>
                                        </div>
                                    @endforeach
                                </div>
                            </div>
                        @endif
                    </div>
                @endforeach
            </div>
        @endif
    </div>
</div>
