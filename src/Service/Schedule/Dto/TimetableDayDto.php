<?php

declare(strict_types=1);

namespace Moex\Core\Service\Schedule\Dto;

/**
 * Строка timetable: день недели режима торгов.
 */
final readonly class TimetableDayDto
{
    public function __construct(
        /** 1 (понедельник) … 7 (воскресенье). */
        public int $weekDay,
        public int $isWorkDay,
        public ?string $startTime = null,
        public ?string $stopTime = null,
    ) {
    }
}
