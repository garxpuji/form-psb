@extends('layouts.app', ['title' => 'Masuk - ISP Auto-PSB'])

@section('content')
<main
    class="flex min-h-dvh flex-col items-center justify-center bg-[#F7F8FA] px-5 py-10"
    x-data="{ submitting: false, showPassword: false }">
    <div class="w-full max-w-[356px]">
        <header class="mb-7 flex flex-col items-center text-center">
            <img
                src="{{ asset('images/gayuhnet-logo.png') }}"
                alt="GayuhNet"
                width="480"
                height="420"
                fetchpriority="high"
                class="h-auto w-[148px]">
            <h1 class="mt-5 text-[20px] font-semibold tracking-tight text-[#18181B]">
                Masuk ke akun
            </h1>
        </header>

        @if ($errors->any())
        <div class="mb-5 rounded-md border border-[#FECACA] bg-[#FEF2F2] px-3.5 py-2.5 text-xs font-medium text-[#B91C1C]" role="alert">
            @foreach ($errors->getMessages() as $field => $messages)
            <p id="err-{{ $field }}">{{ implode(' ', $messages) }}</p>
            @endforeach
        </div>
        @endif

        <form
            method="POST"
            action="{{ route('login.submit') }}"
            class="space-y-4"
            @submit="submitting = true">
            @csrf

            <div>
                <label for="username" class="mb-1.5 block text-[13px] font-medium text-[#18181B]">
                    Username
                </label>
                <input
                    id="username"
                    name="username"
                    type="text"
                    value="{{ old('username') }}"
                    required
                    autofocus
                    autocomplete="username"
                    autocapitalize="none"
                    aria-invalid="{{ $errors->has('username') ? 'true' : 'false' }}"
                    @if ($errors->has('username')) aria-describedby="err-username" @endif
                    placeholder="Masukkan username"
                    class="block min-h-[44px] w-full rounded-md border {{ $errors->has('username') ? 'border-[#B91C1C] bg-[#FEF2F2]' : 'border-border-control bg-white' }} px-3 py-2.5 text-base text-[#18181B] transition focus:border-[#393681] focus:outline-none focus:ring-2 focus:ring-[#393681]/15 sm:text-sm">
            </div>

            <div>
                <label for="password" class="mb-1.5 block text-[13px] font-medium text-[#18181B]">
                    Password
                </label>
                <div class="relative flex items-center">
                    <input
                        id="password"
                        name="password"
                        :type="showPassword ? 'text' : 'password'"
                        required
                        autocomplete="current-password"
                        aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}"
                        @if ($errors->has('password')) aria-describedby="err-password" @endif
                        placeholder="Masukkan password"
                        class="block min-h-[44px] w-full rounded-md border {{ $errors->has('password') ? 'border-[#B91C1C] bg-[#FEF2F2]' : 'border-border-control bg-white' }} py-2.5 pl-3 pr-12 text-base text-[#18181B] transition focus:border-[#393681] focus:outline-none focus:ring-2 focus:ring-[#393681]/15 sm:text-sm">
                    <button
                        type="button"
                        @click="showPassword = !showPassword"
                        :aria-pressed="showPassword ? 'true' : 'false'"
                        :aria-label="showPassword ? 'Sembunyikan password' : 'Tampilkan password'"
                        class="absolute right-1 inline-flex h-11 w-11 items-center justify-center rounded text-[#52525B] transition hover:bg-[#F4F4F5] hover:text-[#18181B]">
                        <span x-show="!showPassword">
                            <x-gn-icon name="eye" class="h-[18px] w-[18px]" />
                        </span>
                        <span x-show="showPassword" x-cloak>
                            <x-gn-icon name="eye-off" class="h-[18px] w-[18px]" />
                        </span>
                    </button>
                </div>
            </div>

            <label for="remember" class="inline-flex min-h-[44px] items-center gap-2.5 text-[13px] text-[#52525B] select-none">
                <input
                    id="remember"
                    name="remember"
                    type="checkbox"
                    value="1"
                    @checked(old('remember', true))
                    class="h-4 w-4 shrink-0 rounded border-border-control accent-[#393681]">
                <span>Ingat saya</span>
            </label>

            <button
                type="submit"
                :disabled="submitting"
                class="flex min-h-[44px] w-full items-center justify-center gap-2 rounded-md bg-[#393681] px-4 py-2.5 text-sm font-medium text-white transition hover:bg-[#2D296B] active:bg-[#242159] disabled:opacity-60">
                <svg
                    x-show="submitting"
                    x-cloak
                    class="h-4 w-4 animate-spin text-white"
                    xmlns="http://www.w3.org/2000/svg"
                    fill="none"
                    viewBox="0 0 24 24"
                    aria-hidden="true">
                    <circle class="opacity-25" cx="12" cy="12" r="10" stroke="currentColor" stroke-width="4"></circle>
                    <path class="opacity-75" fill="currentColor" d="M4 12a8 8 0 018-8v4a4 4 0 00-4 4H4z"></path>
                </svg>
                <span x-text="submitting ? 'Memeriksa akun...' : 'Masuk'">Masuk</span>
            </button>
        </form>

        <footer class="mt-8 flex items-center justify-center gap-2 text-xs text-ink-muted">
            <span>GayuhNet</span>
            <span class="inline-block h-[5px] w-[5px] rounded-full bg-[#F28B12]" aria-hidden="true"></span>
            <span>PSB</span>
        </footer>
    </div>
</main>
@endsection
