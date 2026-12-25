@props([
    'status' => 'pending',
    'label' => null,
])

@php
$map = match ($status) {
    'success' => [
        'pill' => 'gn-status-pill gn-status-success',
        'dot' => 'bg-[#16A34A]',
        'default' => 'Sukses',
    ],
    'failed' => [
        'pill' => 'gn-status-pill gn-status-failed',
        'dot' => 'bg-[#DC2626]',
        'default' => 'Gagal',
    ],
    'pending' => [
        'pill' => 'gn-status-pill gn-status-pending',
        'dot' => 'bg-[#CA8A04]',
        'default' => 'Antre',
    ],
    'unmatched' => [
        'pill' => 'gn-status-pill gn-status-unmatched',
        'dot' => 'bg-[#71717A]',
        'default' => 'Unmatched',
    ],
    'skipped' => [
        'pill' => 'gn-status-pill gn-status-skipped',
        'dot' => 'bg-[#A1A1AA]',
        'default' => 'Skipped',
    ],
    default => [
        'pill' => 'gn-status-pill gn-status-skipped',
        'dot' => 'bg-[#A1A1AA]',
        'default' => ucfirst((string) $status),
    ],
};
$text = $label ?? $map['default'];
@endphp

<span {{ $attributes->merge(['class' => $map['pill']]) }}>
    <span class="h-[7px] w-[7px] shrink-0 rounded-full {{ $map['dot'] }}" aria-hidden="true"></span>
    <span>{{ $text }}</span>
</span>
