<?php

declare(strict_types=1);

namespace App\Services;

use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;

/**
 * Reads the status written by scripts/backup-form-psb.sh and leaves requests for it.
 *
 * The backup runs as root outside the web process. The application never gets access to the backup files,
 * because they contain ID card photos and every application secret.
 */
class BackupMonitor
{
    public const STATE_UNAVAILABLE = 'unavailable';

    public const STATE_REQUESTED = 'requested';

    public const STATE_RUNNING = 'running';

    public const STATE_SUCCESS = 'success';

    public const STATE_FAILED = 'failed';

    /** A daily backup plus a margin for a slow run. */
    private const MAX_AGE_HOURS = 26;

    private const MAX_RUNNING_HOURS = 2;

    private const MAX_OFFSITE_PENDING_HOURS = 3;

    private const LAST_SENT_KEY = 'backup-offsite:last-sent-at';

    /** Only names produced by the backup script are ever sent. */
    private const OFFSITE_FILE_PATTERN = '/^psb-\d{8}-\d{6}-(?:data|foto)\.tar\.cms(?:\.\d{3})?$/';

    /**
     * @return array{
     *     state: string,
     *     trigger: ?string,
     *     started_at: ?Carbon,
     *     finished_at: ?Carbon,
     *     requested_at: ?Carbon,
     *     message: string,
     *     retention_days: ?int,
     *     offsite: string,
     *     backups: list<array{name: string, created_at: Carbon, size_bytes: int}>
     * }
     */
    public function status(): array
    {
        $raw = is_readable($this->statusFile()) ? file_get_contents($this->statusFile()) : false;
        $data = $raw !== false ? json_decode($raw, true) : null;

        if (! is_array($data)) {
            return [
                'state' => self::STATE_UNAVAILABLE,
                'trigger' => null,
                'started_at' => null,
                'finished_at' => null,
                'requested_at' => null,
                'message' => '',
                'retention_days' => null,
                'offsite' => 'off',
                'backups' => [],
            ];
        }

        $state = (string) ($data['state'] ?? self::STATE_FAILED);
        $message = (string) ($data['message'] ?? '');
        $startedAt = $this->toTime($data['started_at'] ?? null);

        if ($state === self::STATE_RUNNING && ($startedAt === null || $startedAt->lt(now()->subHours(self::MAX_RUNNING_HOURS)))) {
            $state = self::STATE_FAILED;
            $message = 'Backup terhenti sebelum selesai.';
        }

        clearstatcache(true, $this->requestFile());
        $requestedAt = is_file($this->requestFile()) ? $this->toTime(filemtime($this->requestFile())) : null;

        if ($requestedAt !== null && $state !== self::STATE_RUNNING) {
            $state = self::STATE_REQUESTED;
        }

        return [
            'state' => $state,
            'trigger' => isset($data['trigger']) ? (string) $data['trigger'] : null,
            'started_at' => $startedAt,
            'finished_at' => $this->toTime($data['finished_at'] ?? null),
            'requested_at' => $requestedAt,
            'message' => $message,
            'retention_days' => isset($data['retention_days']) ? (int) $data['retention_days'] : null,
            'offsite' => (string) ($data['offsite'] ?? 'off'),
            'backups' => array_values(array_map(fn (array $backup): array => [
                'name' => (string) ($backup['name'] ?? ''),
                'created_at' => $this->toTime($backup['created_at'] ?? 0),
                'size_bytes' => (int) ($backup['size_bytes'] ?? 0),
            ], array_filter((array) ($data['backups'] ?? []), 'is_array'))),
        ];
    }

    /**
     * Ask the root cron job for a new backup. Returns false when the request could not be stored.
     */
    public function request(): bool
    {
        return is_dir(dirname($this->requestFile()))
            && @file_put_contents($this->requestFile(), '') !== false;
    }

    /**
     * Current problem worth alerting about. The key changes when a new alert should be sent.
     *
     * @return array{key: string, message: string}|null
     */
    public function problem(): ?array
    {
        $status = $this->status();

        if ($status['state'] === self::STATE_UNAVAILABLE) {
            return null;
        }

        if ($status['state'] === self::STATE_FAILED) {
            return [
                'key' => 'failed:'.$status['started_at']?->timestamp,
                'message' => 'Backup terakhir gagal: '.($status['message'] !== '' ? $status['message'] : 'penyebab tidak tercatat.'),
            ];
        }

        $latest = $status['backups'][0]['created_at'] ?? null;

        if ($latest !== null && $latest->gte(now()->subHours(self::MAX_AGE_HOURS))) {
            return $this->offsiteProblem($status);
        }

        return [
            'key' => 'overdue:'.now()->toDateString(),
            'message' => $latest === null
                ? 'Belum ada backup yang berhasil.'
                : 'Backup terakhir yang berhasil dibuat '.$latest->format('d/m/Y H:i').', sudah lebih dari '.self::MAX_AGE_HOURS.' jam.',
        ];
    }

    /**
     * Encrypted copies waiting to be sent, oldest first.
     *
     * @return list<string>
     */
    public function pendingOffsiteFiles(): array
    {
        $files = array_values(array_filter(
            glob(config('services.backup.status_dir').'/outbox/psb-*') ?: [],
            fn (string $path): bool => is_file($path)
                && ! is_link($path)
                && preg_match(self::OFFSITE_FILE_PATTERN, basename($path)) === 1
        ));
        sort($files);

        return $files;
    }

    public function lastOffsiteSentAt(): ?Carbon
    {
        return $this->toTime(Cache::get(self::LAST_SENT_KEY));
    }

    public function markOffsiteSent(): void
    {
        Cache::forever(self::LAST_SENT_KEY, now()->timestamp);
    }

    /**
     * @param  array{offsite: string, started_at: ?Carbon}  $status
     * @return array{key: string, message: string}|null
     */
    private function offsiteProblem(array $status): ?array
    {
        if ($status['offsite'] === 'failed') {
            return [
                'key' => 'offsite-failed:'.$status['started_at']?->timestamp,
                'message' => 'Backup di server berhasil, tetapi salinan terenkripsi untuk Telegram gagal dibuat.',
            ];
        }

        $pending = $this->pendingOffsiteFiles();

        if ($pending === []) {
            return null;
        }

        if (config('services.backup.telegram_chat_id') === '') {
            return [
                'key' => 'offsite-unconfigured',
                'message' => 'Salinan backup belum bisa dikirim karena BACKUP_TELEGRAM_CHAT_ID di .env belum diisi.',
            ];
        }

        $oldest = $this->toTime(min(array_map(fn (string $path): int => (int) @filemtime($path), $pending)));

        if ($oldest->gte(now()->subHours(self::MAX_OFFSITE_PENDING_HOURS))) {
            return null;
        }

        return [
            'key' => 'offsite-pending:'.now()->toDateString(),
            'message' => count($pending).' file salinan backup belum terkirim ke Telegram sejak '.$oldest->format('d/m/Y H:i').'.',
        ];
    }

    private function toTime(mixed $timestamp): ?Carbon
    {
        return is_int($timestamp) ? Carbon::createFromTimestamp($timestamp, config('app.timezone')) : null;
    }

    private function statusFile(): string
    {
        return config('services.backup.status_dir').'/status.json';
    }

    private function requestFile(): string
    {
        return config('services.backup.status_dir').'/request/backup';
    }
}
