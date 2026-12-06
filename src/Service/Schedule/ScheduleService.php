<?php

declare(strict_types=1);

namespace Moex\Core\Service\Schedule;

use Moex\Core\Component\Moex\MoexIssComponentInterface;
use Moex\Core\Exception\InfrastructureExceptionInterface;
use Moex\Core\Service\Schedule\Dto\ScheduleResult;
use Moex\Core\Service\Schedule\Dto\TradingSessionDto;
use Moex\Core\Service\Schedule\Dto\WorkingDaysResult;
use Moex\Core\Service\IssDate;
use Override;

final class ScheduleService implements ScheduleServiceInterface
{
    private const MARKET_NAMES = [
        'shares' => 'Акции',
        'bonds' => 'Облигации',
        'futures' => 'Фьючерсы',
        'currency' => 'Валюта',
        'commodity' => 'Товары',
    ];

    public function __construct(
        private readonly MoexIssComponentInterface $moexComponent,
    ) {
    }

    #[Override]
    public function getTradingSchedule(?string $engine = null, ?string $market = null): ScheduleResult
    {
        $query = ['iss.only' => 'sessions'];

        $url = 'engines';
        $urlData = [];

        if ($engine !== null) {
            $url = 'engines/%s';
            $urlData = [$engine];

            if ($market !== null) {
                $url = 'engines/%s/markets/%s';
                $urlData = [$engine, $market];
            }
        }

        try {
            $content = $this->moexComponent->getContent(
                $url . '/trading',
                $urlData,
                $query
            );
        } catch (InfrastructureExceptionInterface $e) {
            return new ScheduleResult(
                success: false,
                error: $e->getMessage(),
            );
        }

        /** @var array{1?: array{sessions?: array<int, array{engine?: string, market?: string, begintime?: string, endtime?: string, openingtime?: string, closingtime?: string, eveningbegintime?: string, eveningendtime?: string, clearingbegintime?: string, clearingendtime?: string}>}} $data */
        $data = json_decode($content ?? '', true);
        $sessions = [];

        foreach ($data[1]['sessions'] ?? [] as $item) {
            $marketKey = $item['market'] ?? '';
            $sessions[] = new TradingSessionDto(
                engine: $item['engine'] ?? '',
                market: $marketKey,
                title: self::MARKET_NAMES[$marketKey] ?? $marketKey,
                startTime: $item['begintime'] ?? null,
                endTime: $item['endtime'] ?? null,
                auctionStart: $item['openingtime'] ?? null,
                auctionEnd: $item['closingtime'] ?? null,
                eveningStart: $item['eveningbegintime'] ?? null,
                eveningEnd: $item['eveningendtime'] ?? null,
                clearingStart: $item['clearingbegintime'] ?? null,
                clearingEnd: $item['clearingendtime'] ?? null,
            );
        }

        return new ScheduleResult(
            success: true,
            sessions: $sessions,
        );
    }

    #[Override]
    public function getWorkingDays(
        string $engine = 'stock',
        ?string $from = null,
        ?string $till = null
    ): WorkingDaysResult {
        $from = IssDate::validate($from) ?? IssDate::today();
        $till = IssDate::validate($till) ?? IssDate::shift($from, '+7 days');
        $request = ['path' => sprintf('engines/%s', $engine), 'query' => ['iss.only' => 'dailytable,timetable']];
        if ($from > $till) {
            return new WorkingDaysResult(
                success: false,
                error: sprintf('Invalid range: from (%s) is later than till (%s).', $from, $till),
                engine: $engine,
                from: $from,
                till: $till,
                request: $request,
            );
        }
        if (IssDate::diffDays($from, $till) > ScheduleResolver::MAX_RANGE_DAYS) {
            return new WorkingDaysResult(
                success: false,
                error: sprintf('Range too long: max %d days.', ScheduleResolver::MAX_RANGE_DAYS),
                engine: $engine,
                from: $from,
                till: $till,
                request: $request,
            );
        }
        try {
            $content = $this->moexComponent->getContent('engines/%s', [$engine], $request['query']);
        } catch (InfrastructureExceptionInterface $e) {
            return new WorkingDaysResult(
                success: false,
                error: $e->getMessage(),
                engine: $engine,
                from: $from,
                till: $till,
                request: $request,
            );
        }
        $data = json_decode($content ?? '', true);
        $timetableBlock = $data[1]['timetable'] ?? null;
        $dailyBlock = $data[1]['dailytable'] ?? null;
        /** @var array<int, array<string, mixed>> $timetableRows */
        $timetableRows = is_array($timetableBlock) ? $timetableBlock : [];
        /** @var array<int, array<string, mixed>> $dailyRows */
        $dailyRows = is_array($dailyBlock) ? $dailyBlock : [];
        if ($timetableRows === []) {
            return new WorkingDaysResult(
                success: false,
                error: sprintf('ISS returned no timetable for engine "%s"', $engine),
                engine: $engine,
                from: $from,
                till: $till,
                request: $request,
            );
        }
        $days = ScheduleResolver::resolve($dailyRows, $timetableRows, $from, $till);

        return new WorkingDaysResult(
            success: true,
            engine: $engine,
            from: $from,
            till: $till,
            days: $days,
            timetable: ScheduleResolver::timetable($timetableRows),
            nextWorkDay: ScheduleResolver::nextWorkDay($days, IssDate::today()),
            request: $request,
        );
    }
}
