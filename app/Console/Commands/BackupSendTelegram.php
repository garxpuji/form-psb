<?php

declare(strict_types=1);

namespace App\Console\Commands;

use App\Services\BackupMonitor;
use App\Services\TelegramService;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;

class BackupSendTelegram extends Command
{
    private const RETRY_KEY = 'backup-offsite:retry-later';

    private const RETRY_MINUTES = 30;

    protected $signature = 'backup:send-telegram
        {--now : Abaikan jeda setelah pengiriman terakhir gagal}';

    protected $description = 'Kirim salinan backup terenkripsi ke grup Telegram khusus backup';

    public function handle(BackupMonitor $monitor, TelegramService $telegramService): int
    {
        $files = $monitor->pendingOffsiteFiles();

        if ($files === []) {
            $this->info('Tidak ada salinan backup yang menunggu dikirim.');

            return self::SUCCESS;
        }

        $chatId = (string) config('services.backup.telegram_chat_id');

        if ($chatId === '') {
            $this->warn('BACKUP_TELEGRAM_CHAT_ID belum diisi.');

            return self::SUCCESS;
        }

        if (! $this->option('now') && Cache::has(self::RETRY_KEY)) {
            $this->info('Pengiriman terakhir gagal, menunggu jeda sebelum mencoba lagi.');

            return self::SUCCESS;
        }

        foreach ($files as $file) {
            // Without delete permission the same file would be sent again on every run.
            $sent = is_writable(dirname($file)) && $telegramService->sendDocument(
                path: $file,
                chatId: $chatId,
                threadId: (int) config('services.backup.telegram_thread_id'),
                caption: 'Backup Form PSB (terenkripsi)'
            );

            if (! $sent) {
                Cache::put(self::RETRY_KEY, true, now()->addMinutes(self::RETRY_MINUTES));
                $this->error('Gagal mengirim '.basename($file).'. File tetap disimpan dan akan dicoba lagi.');

                return self::FAILURE;
            }

            unlink($file);
            $monitor->markOffsiteSent();
            $this->info('Terkirim: '.basename($file));
        }

        Cache::forget(self::RETRY_KEY);

        return self::SUCCESS;
    }
}
