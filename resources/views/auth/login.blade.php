@extends('layouts.app', ['title' => 'Masuk - ISP Auto-PSB'])

@section('content')
<main
    class="flex min-h-dvh flex-col items-center justify-center bg-[#EDF5FC] px-4 py-6 sm:px-6 sm:py-10"
    x-data="{ submitting: false, showPassword: false }">
    <div class="w-full max-w-[400px] overflow-hidden rounded-2xl border-2 border-[#4A7396] bg-white shadow-sm">
        <div class="h-1.5 w-full bg-[#072A47]" aria-hidden="true"></div>

        <div class="p-5 sm:p-7">
            <header class="flex flex-col items-center text-center">
                <img
                    src="{{ asset('images/gayuhnet-logo.png') }}"
                    alt="Gayuhnet"
                    width="480"
                    height="420"
                    fetchpriority="high"
                    class="h-auto w-32 sm:w-36">
                <h1 class="mt-4 text-[clamp(1.125rem,2.4vw,1.3rem)] font-extrabold tracking-tight text-[#06233B]">
                    Masuk ISP Auto-PSB
                </h1>
            </header>

            @if ($errors->any())
            <div class="mt-4 rounded-xl border-2 border-[#DC2626] bg-[#FEE2E2] p-3.5 text-xs font-semibold text-[#991B1B]" role="alert">
                @foreach ($errors->all() as $err)
                <p>{{ $err }}</p>
                @endforeach
            </div>
            @endif

            <form
                method="POST"
                action="{{ route('login.submit') }}"
                class="mt-5 space-y-4"
                @submit="submitting = true">
                @csrf

                <div>
                    <label for="username" class="block text-xs font-bold text-[#06233B]">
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
                        placeholder="Username akun"
                        class="mt-1.5 block min-h-[46px] w-full rounded-lg border-[1.5px] {{ $errors->has('username') ? 'border-[#DC2626] bg-[#FEF2F2]' : 'border-[#4A7396] bg-white' }} px-3.5 py-2.5 text-sm font-semibold text-[#06233B] focus:border-[#005F99]">
                </div>

                <div>
                    <label for="password" class="block text-xs font-bold text-[#06233B]">
                        Password
                    </label>
                    <div class="relative mt-1.5 flex items-center">
                        <input
                            id="password"
                            name="password"
                            :type="showPassword ? 'text' : 'password'"
                            required
                            autocomplete="current-password"
                            aria-invalid="{{ $errors->has('password') ? 'true' : 'false' }}"
                            placeholder="Password akun"
                            class="block min-h-[48px] w-full rounded-lg border-[1.5px] {{ $errors->has('password') ? 'border-[#DC2626] bg-[#FEF2F2]' : 'border-[#4A7396] bg-white' }} py-2.5 pl-3.5 pr-20 text-sm font-semibold text-[#06233B] focus:border-[#005F99]">
                        <button
                            type="button"
                            @click="showPassword = !showPassword"
                            :aria-pressed="showPassword ? 'true' : 'false'"
                            :aria-label="showPassword ? 'Sembunyikan password' : 'Tampilkan password'"
                            class="absolute right-1 inline-flex min-h-[44px] min-w-[56px] items-center justify-center rounded-md border border-[#7FA6C9] bg-[#EDF5FC] px-3 text-xs font-bold text-[#06233B] hover:bg-[#E0F2FE] active:bg-[#D0E6F8]">
                            <span x-text="showPassword ? 'Tutup' : 'Lihat'">Lihat</span>
                        </button>
                    </div>
                </div>

                <label for="remember" class="flex min-h-[44px] items-center gap-3 rounded-lg border border-[#7FA6C9] bg-[#EDF5FC] px-3.5 py-1 text-xs font-bold text-[#06233B] hover:bg-[#E0F2FE]">
                    <input
                        id="remember"
                        name="remember"
                        type="checkbox"
                        value="1"
                        @checked(old('remember', true))
                        class="h-5 w-5 shrink-0 rounded border-[#4A7396] text-[#005F99]">
                    <span>Ingat sesi di perangkat ini</span>
                </label>

                <button
                    type="submit"
                    :disabled="submitting"
                    class="flex min-h-[48px] w-full items-center justify-center gap-2 rounded-xl bg-[#005F99] px-4 py-3 text-sm font-bold text-white transition hover:bg-[#054A78] active:bg-[#043A5E] disabled:opacity-60">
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
        </div>
    </div>
</main>
@endsection
