<?php

namespace Tests\Unit;

use App\Modules\WorkOrders\Enums\WorkOrderStatus;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class WorkOrderStatusTest extends TestCase
{
    /** Las únicas transiciones válidas, según el Issue #23. */
    private const VALID = [
        'received>in_progress',
        'received>cancelled',
        'in_progress>completed',
        'in_progress>cancelled',
        'completed>delivered',
    ];

    /**
     * Todas las combinaciones de origen y destino: 25.
     *
     * @return iterable<string, array{WorkOrderStatus, WorkOrderStatus, bool}>
     */
    public static function everyPair(): iterable
    {
        foreach (WorkOrderStatus::cases() as $from) {
            foreach (WorkOrderStatus::cases() as $to) {
                $key = "{$from->value}>{$to->value}";

                yield $key => [$from, $to, in_array($key, self::VALID, true)];
            }
        }
    }

    #[DataProvider('everyPair')]
    public function test_transition_is_allowed_only_when_listed(WorkOrderStatus $from, WorkOrderStatus $to, bool $expected): void
    {
        $this->assertSame($expected, $from->canTransitionTo($to));
    }

    public function test_open_statuses_are_received_and_in_progress(): void
    {
        $open = array_filter(WorkOrderStatus::cases(), fn (WorkOrderStatus $s) => $s->isOpen());

        $this->assertSame([WorkOrderStatus::Received, WorkOrderStatus::InProgress], array_values($open));
    }

    public function test_items_change_only_while_open(): void
    {
        foreach (WorkOrderStatus::cases() as $status) {
            $this->assertSame($status->isOpen(), $status->allowsItemChanges(), $status->value);
        }
    }

    public function test_final_statuses_are_delivered_and_cancelled(): void
    {
        $final = array_filter(WorkOrderStatus::cases(), fn (WorkOrderStatus $s) => $s->isFinal());

        $this->assertSame([WorkOrderStatus::Delivered, WorkOrderStatus::Cancelled], array_values($final));
    }

    public function test_every_reachable_status_has_a_timestamp_column(): void
    {
        $this->assertNull(WorkOrderStatus::Received->timestampColumn());
        $this->assertSame('started_at', WorkOrderStatus::InProgress->timestampColumn());
        $this->assertSame('completed_at', WorkOrderStatus::Completed->timestampColumn());
        $this->assertSame('delivered_at', WorkOrderStatus::Delivered->timestampColumn());
        $this->assertSame('cancelled_at', WorkOrderStatus::Cancelled->timestampColumn());
    }
}
