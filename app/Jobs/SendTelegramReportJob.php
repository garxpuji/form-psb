<?php

declare(strict_types=1);

namespace App\Jobs;

use App\Models\PsbOrder;
use App\Services\TelegramService;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Queue\Queueable;

/**
 * Re-send a PSB report whose first delivery failed because Telegram was temporarily unreachable.
 */
class SendTelegramReportJob implements ShouldQueue
{
    use Queueable;

    public int $tries = 6;

    public int $timeout = 60;

    /**
     * @return list<int>
     */
    public function backoff(): array
    {
        return [30, 60, 300, 900, 1800];
    }

    public function __construct(
        public readonly int $orderId,
    ) {}

    public function handle(TelegramService $telegramService): void
    {
        $order = PsbOrder::with(['user.telegramGroup', 'odp', 'paket', 'sales'])->find($this->orderId);

        if ($order === null || $order->user === null) {
            return;
        }

        $telegramService->deliverPsbReport($order, $order->user);
    }
}
