<?php

declare(strict_types=1);

namespace Moex\Core\Service\Candle;

use DateTimeImmutable;
use JsonException;
use Moex\Core\Component\Moex\MoexIssComponentInterface;
use Moex\Core\Exception\InfrastructureException;
use Moex\Core\Exception\InfrastructureExceptionInterface;
use Moex\Core\Service\Candle\Dto\CandleDto;
use Override;
use Moex\Core\Service\IssDate;

final class CandleService implements CandleServiceInterface
{
    /**
     * Проверено живьём 2026-12-03: ISS отдаёт не более 500 свечей за запрос,
     * а без from — самые старые (с 2011 года), не свежие.
     */
    public const PAGE_SIZE = 500;
    public const MAX_PAGES = 20;
    public const INTERVALS = [1, 10, 60, 24, 7, 31, 4];

    private const PATH = 'engines/%s/markets/%s/boards/%s/securities/%s/candles';
    private const CURSOR_STEPS = [
        1 => '+1 minute',
        10 => '+10 minutes',
        60 => '+1 hour',
        24 => '+1 day',
        7 => '+7 days',
        31 => '+31 days',
        4 => '+92 days',
    ];

    public function __construct(
        private readonly MoexIssComponentInterface $moexComponent,
    ) {
    }

    #[Override]
    public function getCandles(
        string $security,
        ?string $from = null,
        ?string $to = null,
        string $interval = '10',
        string $engine = 'stock',
        string $market = 'shares',
        string $board = 'TQBR',
        int $maxPages = 1,
        bool $mainSessionOnly = false
    ): CandlesResult {
        $urlData = [$engine, $market, $board, $security];
        $paged = $from !== null && $maxPages > 1 && isset(self::CURSOR_STEPS[(int)$interval]);

        if (!$paged) {
            return $this->fetchPage($urlData, $from, $to, $interval, mainSessionOnly: $mainSessionOnly);
        }

        $till = $to ?? IssDate::today();
        $cursor = $from;
        /** @var array<string, CandleDto> $byBegin */
        $byBegin = [];
        $requests = [];
        $pages = 0;
        $truncated = false;
        while ($pages < min($maxPages, self::MAX_PAGES)) {
            $page = $this->fetchPage($urlData, $cursor, $till, $interval, mainSessionOnly: false);
            if (!$page->success) {
                return new CandlesResult(
                    success: false,
                    error: $page->error,
                    requests: array_merge($requests, $page->requests)
                );
            }
            $requests = array_merge($requests, $page->requests);
            $pages++;
            $count = count($page->candles);
            $lastBegin = null;
            foreach ($page->candles as $candle) {
                $key = $candle->begin->format('Y-m-d H:i:s');
                $byBegin[$key] ??= $candle;
                $lastBegin = $candle->begin;
            }
            // Неполная страница — история дошла до till. Полная — возможно, есть ещё.
            if ($count < self::PAGE_SIZE || $lastBegin === null) {
                break;
            }
            $next = $lastBegin->modify(self::CURSOR_STEPS[(int)$interval]);
            $lastPossible = new DateTimeImmutable($till . ' 23:59:59');
            if ($next > $lastPossible) {
                break;
            }
            $cursor = $next->format('Y-m-d H:i:s');
            if ($pages >= $maxPages) {
                $truncated = true;
            }
        }
        ksort($byBegin);
        $candles = array_values($byBegin);
        if ($mainSessionOnly) {
            $candles = CandleSessionFilter::filter($candles, $interval);
        }

        return new CandlesResult(
            success: true,
            candles: $candles,
            requests: $requests,
            pages: $pages,
            truncated: $truncated,
        );
    }

    /** @param array<int, string> $urlData */
    private function fetchPage(
        array $urlData,
        ?string $from,
        ?string $to,
        string $interval,
        bool $mainSessionOnly
    ): CandlesResult {
        $query = [
            'iss.only' => 'candles',
            'interval' => $interval,
        ];
        if ($from !== null) {
            $query['from'] = $from;
        }
        if ($to !== null) {
            $query['till'] = $to;
        }
        $request = ['path' => sprintf(self::PATH, ...$urlData), 'query' => $query];
        try {
            $content = $this->moexComponent->getContent(self::PATH, $urlData, $query);
            $candles = $this->parseCandles((string)$content);
        } catch (InfrastructureExceptionInterface $e) {
            return new CandlesResult(
                success: false,
                error: $e->getMessage(),
                requests: [$request],
            );
        }
        usort($candles, static fn (CandleDto $a, CandleDto $b): int => $a->begin <=> $b->begin);
        if ($mainSessionOnly) {
            $candles = CandleSessionFilter::filter($candles, $interval);
        }

        return new CandlesResult(
            success: true,
            candles: $candles,
            requests: [$request],
            pages: 1,
        );
    }

    /**
     * @return list<CandleDto>
     */
    private function parseCandles(string $content): array
    {
        try {
            $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InfrastructureException(
                sprintf('Failed to decode MOEX ISS candles response: %s', $e->getMessage()),
                previous: $e
            );
        }
        if (!is_array($data)) {
            throw new InfrastructureException('MOEX ISS candles response is not an array');
        }
        $block = null;
        foreach ($data as $element) {
            if (is_array($element) && array_key_exists('candles', $element)) {
                $block = $element['candles'];
                break;
            }
        }
        if ($block === null) {
            throw new InfrastructureException('Block "candles" not found in MOEX ISS candles response');
        }
        if (!is_array($block)) {
            throw new InfrastructureException('Block "candles" is not a list of rows in MOEX ISS candles response');
        }
        $candles = [];
        foreach ($this->normalizeRows($block) as $row) {
            $candles[] = new CandleDto(
                open: (float)$row['open'],
                close: (float)$row['close'],
                high: (float)$row['high'],
                low: (float)$row['low'],
                value: (float)$row['value'],
                volume: (int)$row['volume'],
                begin: new DateTimeImmutable((string)$row['begin']),
                end: new DateTimeImmutable((string)$row['end']),
            );
        }

        return $candles;
    }

    /**
     * @param array<array-key, mixed> $block
     *
     * @return list<array<array-key, mixed>>
     */
    private function normalizeRows(array $block): array
    {
        if (isset($block['columns'], $block['data']) && is_array($block['columns']) && is_array($block['data'])) {
            $rows = [];
            foreach ($block['data'] as $item) {
                if (!is_array($item)) {
                    continue;
                }
                $row = [];
                foreach ($block['columns'] as $position => $name) {
                    if (is_string($name)) {
                        $row[$name] = $item[$position] ?? null;
                    }
                }
                $rows[] = $row;
            }

            return $rows;
        }
        $rows = [];
        foreach ($block as $row) {
            if (is_array($row)) {
                $rows[] = $row;
            }
        }

        return $rows;
    }
}
