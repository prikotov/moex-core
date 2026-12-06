<?php

declare(strict_types=1);

namespace Moex\Core\Service\Schedule\Dto;

/**
 * Один день торгового календаря.
 */
final readonly class WorkingDayDto
{
    public function __construct(
        public string $date,
        public int $isWorkDay,
        public ?string $startTime = null,
        public ?string $stopTime = null,
        /** Откуда взята строка: dailytable (исключение на конкретную дату) или timetable (день недели). */
        public ?string $source = null,
    ) {
    }
}
