<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\PsbOrder;
use App\Services\TelegramService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

class SendTelegramOrderPhotosJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 3;

    public int $timeout = 60;

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [15, 45, 120];
    }

    public function __construct(
        public readonly int $orderId,
        public readonly string $chatId,
        public readonly ?int $threadId = null,
    ) {}

    public function handle(TelegramService $telegramService): void
    {
        $order = PsbOrder::with('odp')->find($this->orderId);

        if ($order === null) {
            return;
        }

        $telegramService->sendOrderPhotosAlbum(
            order: $order,
            chatId: $this->chatId,
            threadId: $this->threadId,
            throwOnTransientFailure: true,
        );
    }
}
