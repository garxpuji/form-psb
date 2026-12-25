@props([
    'group',
    'icon',
    'title',
])

{{-- Full row on phones so action buttons wrap below instead of covering the text --}}
<div class="flex w-full min-w-0 items-start gap-3.5 sm:w-auto sm:flex-1">
    <span
        class="hidden h-11 w-11 shrink-0 items-center justify-center rounded-xl border border-white/20 bg-white/12 text-white shadow-inner min-[360px]:inline-flex"
        aria-hidden="true">
        <x-gn-icon :name="$icon" class="h-[22px] w-[22px]" />
    </span>

    <div class="min-w-0 flex-1">
        <div class="flex items-center gap-2">
            <span class="inline-block h-[2px] w-3.5 shrink-0 rounded-full bg-[#F28B12]" aria-hidden="true"></span>
            <span class="text-[11px] font-semibold uppercase tracking-[0.09em] text-[#C7CCF0]">{{ $group }}</span>
        </div>

        <div class="mt-1 flex flex-wrap items-center gap-x-2.5 gap-y-1.5">
            <h1 class="text-[21px] font-semibold leading-tight tracking-tight text-white sm:text-[23px]">{{ $title }}</h1>

            @if (isset($meta) && trim((string) $meta) !== '')
                <div class="flex flex-wrap items-center gap-1.5">
                    {{ $meta }}
                </div>
            @endif
        </div>

        @if (trim((string) $slot) !== '')
            <p class="mt-1.5 max-w-3xl text-[13px] leading-snug text-[#D6DAF4]">
                {{ $slot }}
            </p>
        @endif
    </div>
</div>
