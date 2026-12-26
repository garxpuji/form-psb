@extends('layouts.admin', ['title' => 'Backup'])

@php
    use App\Services\BackupMonitor;
    use Illuminate\Support\Number;

    $isBusy = in_array($backup['state'], [BackupMonitor::STATE_REQUESTED, BackupMonitor::STATE_RUNNING], true);
    [$stateLabel, $stateChip] = match ($backup['state']) {
        BackupMonitor::STATE_SUCCESS => ['Berhasil', 'gn-chip-success'],
        BackupMonitor::STATE_FAILED => ['Gagal', 'gn-chip-danger'],
        BackupMonitor::STATE_RUNNING => ['Sedang berjalan', 'gn-chip-warning'],
        BackupMonitor::STATE_REQUESTED => ['Menunggu diproses', 'gn-chip-warning'],
        default => ['Belum terpasang', 'gn-chip-danger'],
    };
    $latest = $backup['backups'][0] ?? null;
    [$offsiteLabel, $offsiteChip] = match (true) {
        $backup['offsite'] === 'failed' => ['Gagal dibuat', 'gn-chip-danger'],
        $offsitePending > 0 => ['Menunggu dikirim', 'gn-chip-warning'],
        $backup['offsite'] === 'off' => ['Belum aktif', ''],
        $offsiteSentAt === null => ['Belum ada', ''],
        default => ['Terkirim', 'gn-chip-success'],
    };
@endphp

@section('content')
<div class="gn-page">
    {{-- Branded Masthead --}}
    <div class="gn-page-head">
        <div class="gn-page-head-hero">
            <div class="gn-page-head-row">
                <x-noc.page-heading group="Sistem" icon="copy" title="Backup">
                    Salinan database, foto pelanggan, dan konfigurasi aplikasi. Dibuat otomatis oleh server setiap hari.
                </x-noc.page-heading>

                @if ($backup['state'] !== BackupMonitor::STATE_UNAVAILABLE)
                    <div class="gn-page-head-actions">
                        @if ($isBusy)
                            <a href="{{ route('admin.backups.index') }}" class="gn-btn gn-btn-hero-secondary">Muat ulang status</a>
                        @else
                            <form method="POST" action="{{ route('admin.backups.store') }}">
                                @csrf
                                <button type="submit" class="gn-btn gn-btn-hero-primary">Backup sekarang</button>
                            </form>
                        @endif
                    </div>
                @endif
            </div>
        </div>
    </div>

    @if ($backup['state'] === BackupMonitor::STATE_UNAVAILABLE)
        <section class="gn-panel px-6 py-12 text-center">
            <div class="text-sm font-medium text-[#18181B]">Backup belum terpasang di server ini</div>
            <p class="mx-auto mt-1 max-w-[52ch] text-[13px] text-ink-muted">
                Pasang skrip dan jadwalnya mengikuti bagian "Cadangan harian" di panduan instalasi VM. Status akan muncul setelah backup pertama berjalan.
            </p>
        </section>
    @else
        <section class="gn-panel overflow-hidden">
            <div class="gn-panel-head">
                <h2 class="text-[13px] font-semibold text-[#18181B]">Status terakhir</h2>
                <span class="gn-chip {{ $stateChip }}">{{ $stateLabel }}</span>
            </div>

            <dl class="grid grid-cols-1 gap-4 p-4 text-[13px] sm:grid-cols-3">
                <div>
                    <dt class="text-ink-muted">Backup terbaru</dt>
                    <dd class="mt-0.5 font-medium text-[#18181B]">
                        @if ($latest)
                            {{ $latest['created_at']->format('d/m/Y H:i') }}
                            <span class="font-normal text-ink-muted">({{ $latest['created_at']->locale('id')->diffForHumans() }})</span>
                        @else
                            Belum ada
                        @endif
                    </dd>
                </div>
                <div>
                    <dt class="text-ink-muted">Ukuran</dt>
                    <dd class="mt-0.5 font-medium tabular-nums text-[#18181B]">{{ $latest ? Number::fileSize($latest['size_bytes'], 1) : '-' }}</dd>
                </div>
                <div>
                    <dt class="text-ink-muted">Proses terakhir dimulai oleh</dt>
                    <dd class="mt-0.5 font-medium text-[#18181B]">{{ $backup['trigger'] === 'panel' ? 'Panel NOC' : 'Jadwal server' }}</dd>
                </div>
            </dl>

            @if ($problem)
                <p role="alert" class="border-t border-[#E4E4E7] bg-[#FEF2F2] px-4 py-3 text-[13px] text-[#991B1B]">
                    {{ $problem['message'] }}
                    @unless (str_starts_with($problem['key'], 'offsite-pending') || str_starts_with($problem['key'], 'offsite-unconfigured'))
                        Periksa <span class="font-mono text-xs">/var/log/form-psb-backup.log</span> di server.
                    @endunless
                </p>
            @elseif ($backup['state'] === BackupMonitor::STATE_REQUESTED && $backup['requested_at']->lt(now()->subMinutes(5)))
                <p role="alert" class="border-t border-[#E4E4E7] bg-[#FFFBEB] px-4 py-3 text-[13px] text-[#92400E]">
                    Permintaan sejak {{ $backup['requested_at']->format('H:i') }} belum diproses. Periksa jadwal cron backup di server.
                </p>
            @endif
        </section>

        <section class="gn-panel mt-5 overflow-hidden">
            <div class="gn-panel-head">
                <h2 class="text-[13px] font-semibold text-[#18181B]">Salinan di Telegram</h2>
                <span class="gn-chip {{ $offsiteChip }}">{{ $offsiteLabel }}</span>
            </div>
            @if ($backup['offsite'] === 'off' && $offsitePending === 0)
                <p class="p-4 text-[13px] text-ink-muted">
                    Backup hanya tersimpan di server ini dan ikut hilang jika server rusak. Cara mengaktifkan salinan terenkripsi ada di panduan instalasi VM.
                </p>
            @else
                <dl class="grid grid-cols-1 gap-4 p-4 text-[13px] sm:grid-cols-3">
                    <div>
                        <dt class="text-ink-muted">Terakhir terkirim</dt>
                        <dd class="mt-0.5 font-medium text-[#18181B]">{{ $offsiteSentAt?->format('d/m/Y H:i') ?? 'Belum pernah' }}</dd>
                    </div>
                    <div>
                        <dt class="text-ink-muted">Menunggu dikirim</dt>
                        <dd class="mt-0.5 font-medium tabular-nums text-[#18181B]">{{ $offsitePending }} file</dd>
                    </div>
                </dl>
            @endif
        </section>

        <section class="gn-panel mt-5 overflow-hidden">
            <div class="gn-panel-head">
                <h2 class="text-[13px] font-semibold text-[#18181B]">Backup tersimpan ({{ count($backup['backups']) }})</h2>
            </div>
            <div class="overflow-x-auto">
                <table class="gn-table gn-table-responsive">
                    <thead>
                        <tr>
                            <th scope="col">Nama</th>
                            <th scope="col">Dibuat</th>
                            <th scope="col">Ukuran</th>
                        </tr>
                    </thead>
                    <tbody>
                        @forelse ($backup['backups'] as $item)
                            <tr>
                                <td data-label="Nama" class="font-mono text-xs text-[#18181B]">{{ $item['name'] }}</td>
                                <td data-label="Dibuat">{{ $item['created_at']->format('d/m/Y H:i') }}</td>
                                <td data-label="Ukuran" class="tabular-nums">{{ Number::fileSize($item['size_bytes'], 1) }}</td>
                            </tr>
                        @empty
                            <tr>
                                <td colspan="3" class="py-8 text-center text-ink-muted">Belum ada backup yang tersimpan.</td>
                            </tr>
                        @endforelse
                    </tbody>
                </table>
            </div>
            <p class="border-t border-[#E4E4E7] bg-[#FAFAFB] px-4 py-3 text-xs leading-relaxed text-ink-muted">
                @if ($backup['retention_days'])
                    Backup yang lebih tua dari {{ $backup['retention_days'] }} hari dihapus otomatis.
                @endif
                File backup berisi foto KTP dan kunci aplikasi, jadi hanya bisa diambil dan dipulihkan langsung di server oleh admin VM.
            </p>
        </section>
    @endif
</div>
@endsection
