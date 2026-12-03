<div>
    <x-page-header title="Siklus Mesin Sterilisasi"
                   subtitle="Satu siklus = satu kali mesin dijalankan. Pengganti lembar pencatatan manual." />

    {{-- Antrean per metode — dasar keputusan kapan mesin Plasma/EO dijalankan. --}}
    <div class="mb-5 grid gap-3 sm:grid-cols-3">
        @foreach ($waiting as $row)
            <div class="card p-4">
                <div class="text-xs text-slate-500">Menunggu mesin · {{ $row['method']->label() }}</div>
                <div class="mt-1 text-2xl font-semibold text-slate-900">{{ $row['count'] }} <span class="text-sm font-normal text-slate-500">paket</span></div>
                @if ($row['cito'] > 0)
                    <div class="mt-1 text-xs font-semibold text-red-600">{{ $row['cito'] }} dari order CITO — pertimbangkan jalankan sekarang</div>
                @endif
            </div>
        @endforeach
    </div>

    <div class="grid gap-5 lg:grid-cols-3">
        <div class="space-y-5 lg:col-span-2">
            <div class="card">
                <div class="border-b border-slate-200 px-5 py-4">
                    <h2 class="text-sm font-semibold text-slate-900">Siklus Berjalan</h2>
                </div>

                @forelse ($running as $cycle)
                    <div wire:key="running-{{ $cycle->id }}" class="border-b border-slate-100 px-5 py-4 last:border-0">
                        <div class="flex flex-wrap items-center justify-between gap-2">
                            <div>
                                <div class="font-mono text-sm font-semibold text-slate-900">{{ $cycle->cycle_number }}</div>
                                <div class="text-xs text-slate-500">
                                    {{ $cycle->sterilizer->name }} · {{ $cycle->method->label() }} ·
                                    mulai {{ $cycle->started_at->format('d/m H:i') }} · {{ $cycle->operator?->name ?? '—' }}
                                </div>
                            </div>
                            <button type="button" wire:click="openFinish({{ $cycle->id }})" class="btn-primary !px-3 !py-1.5 text-sm">
                                Mesin Selesai
                            </button>
                        </div>

                        <div class="mt-2 flex flex-wrap gap-1.5">
                            @forelse ($cycle->packages as $package)
                                <a href="{{ route('packages.show', $package->id) }}" wire:navigate
                                   class="rounded bg-slate-100 px-2 py-0.5 text-xs text-slate-700 hover:bg-slate-200">
                                    {{ $package->public_code }} · {{ $package->displayName() }}
                                </a>
                            @empty
                                <span class="text-xs text-slate-400">Belum ada paket. Scan di Stasiun Scan tahap "Sterilisasi" dan pilih siklus ini.</span>
                            @endforelse
                        </div>

                        @if ($finishingId === $cycle->id)
                            <form wire:submit="finishCycle" class="mt-4 space-y-3 rounded-lg bg-slate-50 p-4 ring-1 ring-slate-200">
                                <div class="grid gap-3 sm:grid-cols-3">
                                    <div>
                                        <label class="field-label">Suhu (°C)</label>
                                        <input wire:model="temperature" type="number" step="0.1" class="field-input !bg-white">
                                        @error('temperature') <p class="field-error">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <label class="field-label">Tekanan (bar)</label>
                                        <input wire:model="pressure" type="number" step="0.01" class="field-input !bg-white">
                                        @error('pressure') <p class="field-error">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <label class="field-label">Lama paparan (menit)</label>
                                        <input wire:model="exposure" type="number" class="field-input !bg-white">
                                        @error('exposure') <p class="field-error">{{ $message }}</p> @enderror
                                    </div>
                                </div>
                                <div class="grid gap-3 sm:grid-cols-2">
                                    <div>
                                        <label class="field-label">Indikator kimia</label>
                                        <select wire:model="chemicalPass" class="field-input !bg-white">
                                            <option value="1">Lolos (warna berubah benar)</option>
                                            <option value="0">Gagal</option>
                                        </select>
                                        @error('chemicalPass') <p class="field-error">{{ $message }}</p> @enderror
                                    </div>
                                    <div>
                                        <label class="field-label">Indikator biologi</label>
                                        <select wire:model="biologicalPass" class="field-input !bg-white">
                                            <option value="">Tidak diuji di siklus ini</option>
                                            <option value="1">Lolos</option>
                                            <option value="0">Gagal</option>
                                        </select>
                                    </div>
                                </div>
                                <div>
                                    <label class="field-label">Catatan</label>
                                    <textarea wire:model="notes" rows="2" class="field-input !bg-white"></textarea>
                                </div>
                                <p class="text-xs text-red-700">Kalau ada indikator gagal, semua paket siklus ini otomatis ditarik ke Pengemasan.</p>
                                <div class="flex justify-end gap-2">
                                    <button type="button" wire:click="$set('finishingId', null)" class="btn-secondary">Batal</button>
                                    <button type="submit" class="btn-primary" wire:confirm="Simpan hasil siklus? Hasil tidak bisa diubah lagi.">Simpan Hasil</button>
                                </div>
                            </form>
                        @endif
                    </div>
                @empty
                    <div class="px-5 py-8 text-center text-sm text-slate-400">Tidak ada siklus berjalan.</div>
                @endforelse
            </div>

            <div class="card">
                <div class="border-b border-slate-200 px-5 py-4">
                    <h2 class="text-sm font-semibold text-slate-900">Riwayat Siklus</h2>
                </div>
                <div class="overflow-x-auto">
                    <table class="table-base">
                        <thead>
                            <tr>
                                <th>No. Siklus</th><th>Mesin</th><th>Waktu</th><th>Parameter</th><th>Indikator</th><th>Paket</th><th>Hasil</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($history as $cycle)
                                <tr wire:key="hist-{{ $cycle->id }}">
                                    <td class="font-mono text-xs">{{ $cycle->cycle_number }}</td>
                                    <td>{{ $cycle->sterilizer->name }}</td>
                                    <td class="text-xs">{{ $cycle->started_at->format('d/m H:i') }}–{{ $cycle->finished_at?->format('H:i') }}</td>
                                    <td class="text-xs">
                                        {{ $cycle->temperature_c ? $cycle->temperature_c.'°C' : '—' }} ·
                                        {{ $cycle->pressure_bar ? $cycle->pressure_bar.' bar' : '—' }} ·
                                        {{ $cycle->exposure_minutes ? $cycle->exposure_minutes.' mnt' : '—' }}
                                    </td>
                                    <td class="text-xs">
                                        Kimia: {{ $cycle->chemical_indicator_pass ? 'lolos' : 'gagal' }}<br>
                                        Biologi: {{ is_null($cycle->biological_indicator_pass) ? 'belum ada' : ($cycle->biological_indicator_pass ? 'lolos' : 'gagal') }}
                                        @if (is_null($cycle->biological_indicator_pass) && $cycle->result === \App\Enums\CycleResult::Passed)
                                            <div class="mt-1 flex gap-1">
                                                <button type="button" wire:click="recordBiological({{ $cycle->id }}, '1')" class="rounded bg-emerald-50 px-1.5 py-0.5 text-emerald-700 ring-1 ring-emerald-200 hover:bg-emerald-100">BI lolos</button>
                                                <button type="button" wire:click="recordBiological({{ $cycle->id }}, '0')"
                                                        wire:confirm="Indikator biologi GAGAL? Semua paket siklus ini akan ditarik, termasuk yang sudah di gudang/unit."
                                                        class="rounded bg-red-50 px-1.5 py-0.5 text-red-700 ring-1 ring-red-200 hover:bg-red-100">BI gagal</button>
                                            </div>
                                        @endif
                                    </td>
                                    <td>{{ $cycle->packages_count }}</td>
                                    <td>
                                        <x-state-pill :state="$cycle->result" />
                                        @if ($isAdmin)
                                            <button type="button" wire:click="openEdit({{ $cycle->id }})" class="ml-1 text-xs text-teal-700 hover:underline">Koreksi</button>
                                        @endif
                                    </td>
                                </tr>
                                @if ($editingId === $cycle->id)
                                    <tr wire:key="edit-{{ $cycle->id }}">
                                        <td colspan="7" class="bg-slate-50">
                                            <form wire:submit="saveEdit" class="flex flex-wrap items-end gap-2">
                                                <textarea wire:model="editNotes" rows="2" class="field-input flex-1 !bg-white" placeholder="Catatan siklus"></textarea>
                                                <button type="button" wire:click="$set('editingId', null)" class="btn-secondary">Batal</button>
                                                <button type="submit" class="btn-primary">Simpan Koreksi</button>
                                            </form>
                                        </td>
                                    </tr>
                                @endif
                            @empty
                                <tr><td colspan="7" class="py-6 text-center text-sm text-slate-400">Belum ada siklus selesai.</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="px-5 py-3">{{ $history->links() }}</div>
            </div>
        </div>

        <div class="space-y-5">
            <div class="card p-5">
                <h2 class="mb-3 text-sm font-semibold text-slate-900">Mulai Siklus Baru</h2>
                <form wire:submit="startCycle" class="space-y-3">
                    <select wire:model="sterilizerId" class="field-input">
                        <option value="">— Pilih mesin —</option>
                        @foreach ($sterilizers->where('is_active', true) as $sterilizer)
                            <option value="{{ $sterilizer->id }}">{{ $sterilizer->name }} ({{ $sterilizer->method->label() }})</option>
                        @endforeach
                    </select>
                    @error('sterilizerId') <p class="field-error">{{ $message }}</p> @enderror
                    <button type="submit" class="btn-primary w-full">Mulai Siklus</button>
                </form>
                <p class="mt-3 text-xs text-slate-500">
                    Plasma/EO biasanya ditunggu sampai paketnya cukup banyak, kecuali ada CITO — keputusan tim CSSD.
                </p>
            </div>

            @if ($isAdmin)
                <div class="card p-5">
                    <h2 class="mb-3 text-sm font-semibold text-slate-900">Mesin Sterilisasi</h2>
                    <ul class="mb-4 space-y-1.5 text-sm">
                        @foreach ($sterilizers as $sterilizer)
                            <li wire:key="ster-{{ $sterilizer->id }}" class="flex items-center justify-between gap-2">
                                <span @class(['text-slate-400 line-through' => ! $sterilizer->is_active])>
                                    {{ $sterilizer->name }} <span class="text-xs text-slate-500">({{ $sterilizer->method->label() }})</span>
                                </span>
                                <button type="button" wire:click="toggleSterilizer({{ $sterilizer->id }})" class="text-xs text-teal-700 hover:underline">
                                    {{ $sterilizer->is_active ? 'Nonaktifkan' : 'Aktifkan' }}
                                </button>
                            </li>
                        @endforeach
                    </ul>
                    <form wire:submit="addSterilizer" class="space-y-2">
                        <input wire:model="newSterilizerName" type="text" class="field-input" placeholder="Nama mesin, mis. Autoclave 2">
                        @error('newSterilizerName') <p class="field-error">{{ $message }}</p> @enderror
                        <select wire:model="newSterilizerMethod" class="field-input">
                            @foreach ($methodOptions as $value => $label)
                                <option value="{{ $value }}">{{ $label }}</option>
                            @endforeach
                        </select>
                        <button type="submit" class="btn-secondary w-full">+ Tambah Mesin</button>
                    </form>
                </div>
            @endif
        </div>
    </div>
</div>
