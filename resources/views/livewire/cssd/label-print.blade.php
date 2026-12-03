<div>
    <div class="print:hidden">
        <x-page-header title="Cetak Label QR" subtitle="Tempelkan label pada kemasan alat sebelum masuk sterilisasi.">
            <x-slot:actions>
                <button onclick="window.print()" class="btn-primary">Cetak</button>
            </x-slot:actions>
        </x-page-header>

        <div class="card mb-5 flex flex-wrap gap-3 p-4">
            <select wire:model.live="orderId" class="field-input sm:max-w-sm">
                <option value="">Semua order</option>
                @foreach ($orderOptions as $order)
                    <option value="{{ $order->id }}">{{ $order->order_number }} — {{ $order->originUnit->name }}</option>
                @endforeach
            </select>

            <input wire:model.live.debounce.300ms="search" type="search"
                   placeholder="Cari kode label…" class="field-input font-mono sm:max-w-xs">
        </div>

        @if ($packages->isEmpty())
            <x-empty-state title="Tidak ada label untuk dicetak"
                           description="Pilih order yang sudah didata, atau cari kode label tertentu." />
        @else
            <p class="mb-3 text-sm text-slate-500">{{ $packages->count() }} label siap cetak.</p>
        @endif
    </div>

    <div class="grid grid-cols-2 gap-3 sm:grid-cols-3 lg:grid-cols-4 print:grid-cols-3 print:gap-2">
        @foreach ($packages as $package)
            <div wire:key="label-{{ $package->id }}"
                 class="break-inside-avoid rounded-lg border-2 border-slate-800 bg-white p-3 print:rounded-none">
                <div class="flex justify-center">
                    <div class="h-[110px] w-[110px] [&>svg]:h-full [&>svg]:w-full">
                        {!! $qrSvgs[$package->id] !!}
                    </div>
                </div>

                <div class="mt-2 text-center font-mono text-sm font-bold tracking-wider text-slate-900">
                    {{ $package->public_code }}
                </div>

                <div class="mt-1 text-center text-xs font-medium leading-tight text-slate-800">
                    {{ $package->displayName() }}
                </div>

                <div class="mt-1 flex justify-between border-t border-slate-300 pt-1 text-[10px] text-slate-600">
                    <span>{{ $package->originUnit->code }}</span>
                    <span>{{ $package->displayQuantity() }}</span>
                </div>

                @if ($package->currentDeliveryOrder)
                    <div class="text-center text-[10px] text-slate-500">{{ $package->currentDeliveryOrder->order_number }}</div>
                @endif

                {{-- Label dicetak saat pengemasan, sebelum masuk mesin: tanggal steril & ED
                     baru diketahui setelah masuk siklus. Kalau belum, sisakan kolom tulis tangan. --}}
                <div class="mt-1 border-t border-slate-300 pt-1 text-[10px] leading-snug text-slate-700">
                    <div class="flex justify-between"><span>Metode</span><span class="font-semibold">{{ $package->effectiveSterilizationMethod()->label() }}</span></div>
                    <div class="flex justify-between"><span>Tgl steril</span><span>{{ $package->sterilized_at?->format('d/m/Y') ?? '______' }}</span></div>
                    <div class="flex justify-between"><span>ED</span><span class="font-semibold">{{ $package->sterilization_expired_at?->format('d/m/Y') ?? '______' }}</span></div>
                </div>
            </div>
        @endforeach
    </div>
</div>

@push('styles')
<style>
    @media print {
        @page { margin: 8mm; }
        nav, header, footer { display: none !important; }
        body { background: white !important; }
    }
</style>
@endpush
