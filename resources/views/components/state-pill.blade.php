@props(['state', 'label' => null])

{{-- Menerima enum apa pun yang punya label() dan colorClasses(): status order, status alat, atau zona.
     :label opsional untuk menimpa teks bawaan (mis. status order yang bergantung cara serah). --}}
<span class="inline-flex items-center whitespace-nowrap rounded-full px-2 py-0.5 text-xs font-medium ring-1 {{ $state->colorClasses() }}">
    {{ $label ?? $state->label() }}
</span>
