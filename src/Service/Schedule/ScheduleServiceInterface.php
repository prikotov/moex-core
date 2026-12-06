<?php

declare(strict_types=1);

namespace Moex\Core\Service\Schedule;

use Moex\Core\Service\Schedule\Dto\ScheduleResult;
use Moex\Core\Service\Schedule\Dto\WorkingDaysResult;

interface ScheduleServiceInterface
{
    public function getTradingSchedule(?string $engine = null, ?string $market = null): ScheduleResult;

    /**
     * Торговый календарь режима на диапазон дат: блоки dailytable (исключения —
     * праздники и особые дни) и timetable (расписание по дням недели) с резолвом
     * на клиенте. По умолчанию — сегодня и неделя вперёд.
     *
     * @param string $engine режим (stock, currency, …)
     */
    public function getWorkingDays(
        string $engine = 'stock',
        ?string $from = null,
        ?string $till = null
    ): WorkingDaysResult;
}
