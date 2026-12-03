@props(['id', 'icon', 'title'])

{{-- Satu kartu topik di halaman Panduan Penggunaan. --}}
<div id="{{ $id }}" class="card mt-5 overflow-hidden scroll-mt-4">
    <div class="border-b border-slate-200 px-5 py-4 text-sm font-semibold text-slate-900">{{ $icon }} {{ $title }}</div>
    <div class="space-y-2 px-5 py-4 text-sm leading-relaxed text-slate-700 [&_ol]:list-decimal [&_ol]:space-y-1 [&_ol]:pl-5 [&_ul]:list-disc [&_ul]:space-y-1 [&_ul]:pl-5">
        {{ $slot }}
    </div>
</div>
