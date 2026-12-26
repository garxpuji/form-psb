<?php

declare(strict_types=1);

namespace App\Services;

use App\Exceptions\TelegramTransientException;
use App\Jobs\SendTelegramOrderPhotosJob;
use App\Jobs\SendTelegramReportJob;
use App\Models\PsbOrder;
use App\Models\TelegramGroup;
use App\Models\User;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Storage;
use InvalidArgumentException;
use RuntimeException;

class TelegramService
{
    /** Seconds allowed for one upload; the largest backup part is 45 MB. */
    private const DOCUMENT_TIMEOUT = 300;

    public const FAILED_POE_IP_LABEL = '⚠️ GAGAL AUTO-CONFIG (CEK NOC)';

    /**
     * @return array{successful: bool, message: string}
     */
    public function testConnection(): array
    {
        $botToken = trim((string) config('services.telegram.bot_token', ''));

        if ($botToken === '') {
            return ['successful' => false, 'message' => 'TELEGRAM_BOT_TOKEN belum diatur.'];
        }

        try {
            $response = Http::timeout((int) config('services.telegram.timeout', 15))
                ->withoutRedirecting()
                ->get("https://api.telegram.org/bot{$botToken}/getMe");
        } catch (ConnectionException) {
            return ['successful' => false, 'message' => 'API Telegram tidak dapat dijangkau. Periksa koneksi internet server.'];
        } catch (InvalidArgumentException) {
            return ['successful' => false, 'message' => 'Format TELEGRAM_BOT_TOKEN tidak valid.'];
        }

        if (in_array($response->status(), [401, 404], true)) {
            return ['successful' => false, 'message' => 'Telegram menolak token bot. Periksa TELEGRAM_BOT_TOKEN.'];
        }

        $username = $response->json('result.username');

        if (! $response->successful() || $response->json('ok') !== true || ! is_string($username) || $username === '') {
            return ['successful' => false, 'message' => 'API Telegram gagal memberikan identitas bot. Coba lagi.'];
        }

        return ['successful' => true, 'message' => "API Telegram terhubung sebagai @{$username}."];
    }

    public function resolveTargetGroup(User $user): TelegramGroup
    {
        $user->loadMissing('telegramGroup');

        if ($user->telegram_group_id !== null && $user->telegramGroup !== null && ! $user->telegramGroup->is_all_team) {
            return $user->telegramGroup;
        }

        $allTeamGroup = TelegramGroup::where('is_all_team', true)->first();

        if ($allTeamGroup === null) {
            throw new RuntimeException('Grup Telegram ALL TEAM PSB (is_all_team = true) belum dikonfigurasi di database.');
        }

        return $allTeamGroup;
    }

    public function isNonTeamUser(User $user): bool
    {
        $user->loadMissing('telegramGroup');

        return $user->telegram_group_id === null
            || $user->telegramGroup === null
            || $user->telegramGroup->is_all_team;
    }

    public function formatOrderMessage(PsbOrder $order, ?User $user = null): string
    {
        $order->loadMissing(['odp', 'paket', 'sales', 'user.telegramGroup']);
        $targetUser = $user ?? $order->user;

        $poeOrIp = ($order->status_sync === 'success' && ! empty($order->hasil_poe_ip))
            ? $order->hasil_poe_ip
            : self::FAILED_POE_IP_LABEL;

        $deviceLine = $order->usesSerialNumber()
            ? "SN           : {$order->mac_address}"
            : "MAC          : {$order->mac_address}";

        $lines = [
            "NAMA         : {$order->nama_pelanggan}",
            "Alamat.      : {$order->alamat}",
            "SHARELOC     : {$order->shareloc}",
            "NO.TLP       : {$order->no_tlp}",
            "ODP          : {$order->displayOdpName()}",
            "PORT         : {$order->port}",
            "PAKET        : {$order->paket?->nama_paket}",
            $deviceLine,
            "POE/IP       : {$poeOrIp}",
            "BRAND ROUTER : {$order->brand_router}",
            "JARAK KABEL  : {$order->jarak_kabel}",
            "SIGNAL ODP   : {$order->signal_odp}",
            "SIGNAL ONT   : {$order->signal_ont}",
            'SALES        : '.($order->sales?->kode_sales_ip ?? 'TANPA SALES'),
            "NAMA TEKNISI : {$order->nama_teknisi}",
            '[AUTO-NOC]',
        ];

        $body = implode("\n", $lines);

        if ($targetUser !== null && $this->isNonTeamUser($targetUser)) {
            return "[NON-TIM PSB]\n".$body;
        }

        return $body;
    }

    /**
     * Send the PSB report now, or queue it for another attempt when Telegram is temporarily unreachable.
     * Never throws, so a Telegram outage cannot break order submission.
     */
    public function sendPsbReport(PsbOrder $order, ?User $user = null): bool
    {
        $order->loadMissing(['user.telegramGroup', 'odp', 'paket', 'sales']);
        $targetUser = $user ?? $order->user;

        if ($targetUser === null) {
            Log::warning('TelegramService: Tidak dapat mengirim laporan karena user order tidak ditemukan.', [
                'order_id' => $order->id,
            ]);

            return false;
        }

        try {
            return $this->deliverPsbReport($order, $targetUser);
        } catch (TelegramTransientException $e) {
            Log::warning('TelegramService: Laporan PSB belum terkirim dan akan dikirim ulang.', [
                'order_id' => $order->id,
                'error' => $e->getMessage(),
            ]);

            $this->queueReportRetry($order);

            return false;
        } catch (\Throwable $e) {
            Log::error('TelegramService: Gagal mengirim laporan PSB ke Telegram.', [
                'order_id' => $order->id,
                'error' => $this->redactBotToken($e->getMessage()),
            ]);

            return false;
        }
    }

    /**
     * Send the report text, then queue its photos.
     *
     * @throws TelegramTransientException when sending again later can succeed
     */
    public function deliverPsbReport(PsbOrder $order, User $targetUser): bool
    {
        $group = $this->resolveTargetGroup($targetUser);

        $sentText = $this->sendMessage(
            chatId: $group->chat_id,
            text: $this->formatOrderMessage($order, $targetUser),
            threadId: $group->thread_id,
            throwOnTransientFailure: true,
        );

        SendTelegramOrderPhotosJob::dispatch(
            orderId: $order->id,
            chatId: (string) $group->chat_id,
            threadId: $group->thread_id,
        )->afterCommit();

        return $sentText;
    }

    private function queueReportRetry(PsbOrder $order): void
    {
        try {
            SendTelegramReportJob::dispatch($order->id)->delay(now()->addSeconds(30))->afterCommit();
        } catch (\Throwable $e) {
            Log::error('TelegramService: Kirim ulang laporan PSB gagal dijadwalkan.', [
                'order_id' => $order->id,
                'error' => $this->redactBotToken($e->getMessage()),
            ]);
        }
    }

    public function sendOrderPhotosAlbum(
        PsbOrder $order,
        string|int $chatId,
        ?int $threadId = null,
        bool $throwOnTransientFailure = false
    ): bool {
        $botToken = trim((string) config('services.telegram.bot_token', ''));
        if ($botToken === '') {
            return false;
        }

        $localDisk = Storage::disk('local');
        $publicDisk = Storage::disk('public');
        $mediaItems = [];
        $attachments = [];
        $index = 0;

        foreach ($order->photoFields() as $field => $label) {
            $relPath = (string) ($order->{$field} ?? '');
            if ($relPath === '') {
                continue;
            }

            $contents = null;
            if ($localDisk->exists($relPath)) {
                $contents = $localDisk->get($relPath);
            } elseif ($publicDisk->exists($relPath)) {
                $contents = $publicDisk->get($relPath);
            }

            if ($contents === null) {
                continue;
            }

            $attachKey = "photo_{$index}";
            $attachments[$attachKey] = [
                'contents' => $contents,
                'filename' => basename($relPath),
            ];

            $mediaItems[] = [
                'type' => 'photo',
                'media' => "attach://{$attachKey}",
                'caption' => "{$label} - {$order->nama_pelanggan} ({$order->displayOdpName()} P:{$order->port})",
            ];
            $index++;
        }

        if ($mediaItems === []) {
            return false;
        }

        $timeout = (int) config('services.telegram.timeout', 15);
        $url = "https://api.telegram.org/bot{$botToken}/sendMediaGroup";

        $request = Http::timeout($timeout)->asMultipart();
        foreach ($attachments as $key => $fileData) {
            $request = $request->attach($key, $fileData['contents'], $fileData['filename']);
        }

        $payload = [
            'chat_id' => (string) $chatId,
            'media' => json_encode($mediaItems),
        ];

        if ($threadId !== null && $threadId > 0) {
            $payload['message_thread_id'] = (string) $threadId;
        }

        try {
            $response = $request->connectTimeout(min($timeout, 5))->post($url, $payload);
        } catch (ConnectionException $e) {
            $safeError = $this->redactBotToken($e->getMessage());
            Log::warning('TelegramService: Koneksi gagal saat mengirim album foto PSB ke Telegram.', [
                'order_id' => $order->id,
                'error' => $safeError,
            ]);

            if ($throwOnTransientFailure) {
                // Not chained: failed_jobs would store the original message with the bot token.
                throw new RuntimeException('Koneksi Telegram gagal saat mengirim album foto: '.$safeError);
            }

            return false;
        }

        if (! $response->successful()) {
            $status = $response->status();
            Log::warning('TelegramService: Gagal mengirim album foto PSB ke Telegram.', [
                'order_id' => $order->id,
                'status' => $status,
                'body' => $this->redactBotToken($response->body()),
            ]);

            if ($throwOnTransientFailure && ($status === 429 || $status >= 500)) {
                throw new RuntimeException("Telegram sendMediaGroup mengembalikan HTTP {$status}.");
            }

            return false;
        }

        return true;
    }

    public function sendMessage(
        string|int $chatId,
        string $text,
        ?int $threadId = null,
        ?int $replyToMessageId = null,
        ?string $parseMode = null,
        bool $throwOnTransientFailure = false
    ): bool {
        $botToken = trim((string) config('services.telegram.bot_token', ''));

        if ($botToken === '') {
            Log::warning('TelegramService: TELEGRAM_BOT_TOKEN belum diatur di environment. Pesan diabaikan.', [
                'chat_id' => $chatId,
                'thread_id' => $threadId,
            ]);

            return false;
        }

        $timeout = (int) config('services.telegram.sync_timeout', 5);
        $url = "https://api.telegram.org/bot{$botToken}/sendMessage";

        $payload = [
            'chat_id' => (string) $chatId,
            'text' => $text,
        ];

        if ($threadId !== null && $threadId > 0) {
            $payload['message_thread_id'] = $threadId;
        }

        if ($replyToMessageId !== null && $replyToMessageId > 0) {
            $payload['reply_to_message_id'] = $replyToMessageId;
        }

        if ($parseMode !== null) {
            $payload['parse_mode'] = $parseMode;
        }

        try {
            $response = Http::connectTimeout(min($timeout, 3))
                ->timeout($timeout)
                ->withoutRedirecting()
                ->post($url, $payload);
        } catch (ConnectionException $e) {
            if (! $throwOnTransientFailure) {
                throw $e;
            }

            // Not chained: the original message contains the bot token and failed_jobs stores the full chain.
            throw new TelegramTransientException('Koneksi ke Telegram gagal: '.$this->redactBotToken($e->getMessage()));
        }

        if (! $response->successful()) {
            Log::error('TelegramService: API Telegram mengembalikan status error.', [
                'status' => $response->status(),
                'body' => $this->redactBotToken($response->body()),
                'chat_id' => $chatId,
            ]);

            if ($throwOnTransientFailure && ($response->status() === 429 || $response->serverError())) {
                throw new TelegramTransientException("Telegram sendMessage mengembalikan HTTP {$response->status()}.");
            }

            return false;
        }

        return true;
    }

    /**
     * Send an operational alert to the NOC group, or to the ALL TEAM PSB group when no NOC chat is configured.
     * Never throws, so scheduled monitors keep running while Telegram is down.
     */
    public function sendNocAlert(string $text): bool
    {
        try {
            $chatId = (string) config('services.telegram.noc_chat_id', '');
            $threadId = (int) config('services.telegram.noc_thread_id', 0);

            if ($chatId === '') {
                $group = TelegramGroup::where('is_all_team', true)->first();

                if ($group === null) {
                    Log::warning('TelegramService: Peringatan NOC tidak terkirim karena grup tujuan belum dikonfigurasi.');

                    return false;
                }

                $chatId = (string) $group->chat_id;
                $threadId = (int) $group->thread_id;
            }

            return $this->sendMessage(chatId: $chatId, text: $text, threadId: $threadId);
        } catch (\Throwable $e) {
            Log::error('TelegramService: Gagal mengirim peringatan NOC ke Telegram.', [
                'error' => $this->redactBotToken($e->getMessage()),
            ]);

            return false;
        }
    }

    /**
     * Upload one file as a Telegram document. The file is streamed, so its size does not affect memory usage.
     * Never throws; the caller keeps the file and tries again later when this returns false.
     */
    public function sendDocument(string $path, string $chatId, ?int $threadId = null, string $caption = ''): bool
    {
        $botToken = trim((string) config('services.telegram.bot_token', ''));

        if ($botToken === '') {
            Log::warning('TelegramService: TELEGRAM_BOT_TOKEN belum diatur di environment. Dokumen tidak dikirim.');

            return false;
        }

        $stream = @fopen($path, 'rb');

        if ($stream === false) {
            Log::error('TelegramService: Dokumen tidak bisa dibaca.', ['file' => basename($path)]);

            return false;
        }

        $payload = ['chat_id' => $chatId];

        if ($caption !== '') {
            $payload['caption'] = $caption;
        }

        if ($threadId !== null && $threadId > 0) {
            $payload['message_thread_id'] = (string) $threadId;
        }

        try {
            $response = Http::connectTimeout(5)
                ->timeout(self::DOCUMENT_TIMEOUT)
                ->withoutRedirecting()
                ->attach('document', $stream, basename($path))
                ->post("https://api.telegram.org/bot{$botToken}/sendDocument", $payload);

            if ($response->successful()) {
                return true;
            }

            Log::error('TelegramService: Telegram menolak dokumen.', [
                'file' => basename($path),
                'status' => $response->status(),
                'body' => $this->redactBotToken($response->body()),
            ]);
        } catch (\Throwable $e) {
            Log::error('TelegramService: Gagal mengirim dokumen ke Telegram.', [
                'file' => basename($path),
                'error' => $this->redactBotToken($e->getMessage()),
            ]);
        } finally {
            if (is_resource($stream)) {
                fclose($stream);
            }
        }

        return false;
    }

    private function redactBotToken(string $message): string
    {
        $botToken = trim((string) config('services.telegram.bot_token', ''));

        if ($botToken === '') {
            return $message;
        }

        return str_replace($botToken, '[REDACTED-BOT-TOKEN]', $message);
    }
}
