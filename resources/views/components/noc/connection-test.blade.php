@props(['action', 'label', 'target' => null])

<form method="POST" action="{{ $action }}" {{ $attributes->class(['inline-flex']) }}
    x-data="{ testing: false }" x-on:submit="testing = true" x-on:pageshow.window="testing = false">
    @csrf
    <button type="submit" x-bind:disabled="testing" x-bind:aria-busy="testing"
        class="gn-btn gn-btn-secondary gn-btn-sm disabled:cursor-wait">
        <span x-text="testing ? 'Menguji…' : @js($label)">{{ $label }}</span>
        @if ($target)
            <span class="sr-only">{{ $target }}</span>
        @endif
    </button>
</form>
