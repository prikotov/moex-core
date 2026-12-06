<?php

declare(strict_types=1);

namespace Moex\Core\Service\Schedule\Dto;

final readonly class WorkingDaysResult
{
    /**
     * @param array<WorkingDayDto> $days календарь на диапазон, по одному дню
     * @param array<TimetableDayDto> $timetable расписание по дням недели, как отдал ISS
     * @param WorkingDayDto|null $nextWorkDay первый рабочий день с сегодня (московское время) включительно
     * @param array{path: string, query: array<string, scalar|null>}|null $request
     */
    public function __construct(
        public bool $success,
        public ?string $error = null,
        public string $engine = 'stock',
        public string $from = '',
        public string $till = '',
        public array $days = [],
        public array $timetable = [],
        public ?WorkingDayDto $nextWorkDay = null,
        public ?array $request = null,
    ) {
    }
}
