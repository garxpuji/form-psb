<?php

declare(strict_types=1);

namespace Tests\Feature;

use App\Models\PsbOrder;
use App\Services\GoogleSheetsClient;
use Illuminate\Support\Carbon;
use PHPUnit\Framework\Attributes\DataProvider;
use ReflectionClass;
use Tests\TestCase;

class DueDatePolicyTest extends TestCase
{
    /**
     * @return array<string, array{string, int, int, 3?: int}>
     */
    public static function installDates(): array
    {
        return [
            'tanggal 1' => ['2026-12-01', 1, 0],
            'tanggal 2' => ['2026-12-02', 1, 1],
            'tanggal 15' => ['2026-12-15', 14, 1],
            'tanggal 28' => ['2026-12-28', 27, 1],
            'tanggal 29' => ['2026-12-29', 1, 1, 1],
            'tanggal 30' => ['2026-12-30', 1, 1, 1],
            'tanggal 31' => ['2026-12-31', 1, 1, 1],
        ];
    }

    #[DataProvider('installDates')]
    public function test_billing_and_sheet_share_the_same_due_day(string $installedAt, int $dueDay, int $maxDueIsolir, ?int $monthDueDate = null): void
    {
        $this->assertSame(
            ['due_date' => $dueDay, 'max_due_isolir' => $maxDueIsolir]
                + ($monthDueDate === null ? [] : ['month_due_date' => $monthDueDate]),
            $this->billingSchedule($installedAt),
        );

        $order = new PsbOrder;
        $order->created_at = Carbon::parse($installedAt.' 10:00', 'Asia/Jakarta');
        $order->setRelation('ipSlot', null);

        $row = array_combine(GoogleSheetsClient::HEADERS, app(GoogleSheetsClient::class)->buildOrderRow($order));
        $this->assertSame("Tgl {$dueDay}", $row['Jatuh Tempo']);
    }

    /**
     * Run the CI3 webhook's schedule calculation without booting CodeIgniter.
     *
     * @return array{due_date: int, max_due_isolir: int, month_due_date?: int}
     */
    private function billingSchedule(string $installedAt): array
    {
        defined('BASEPATH') || define('BASEPATH', base_path());
        if (! class_exists('CI_Controller', false)) {
            class_alias(\stdClass::class, 'CI_Controller');
        }
        require_once base_path('scripts/ci3/Psb_sync.php');

        $reflection = new ReflectionClass('Psb_sync');

        return $reflection->getMethod('_compute_due_and_isolir')
            ->invoke($reflection->newInstanceWithoutConstructor(), $installedAt);
    }
}
