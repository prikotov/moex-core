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

final class CandleService implements CandleServiceInterface
{
    public function __construct(
        private readonly MoexIssComponentInterface $moexComponent,
    ) {
    }

    #[Override]
    public function getCandles(
        string $security,
        ?string $from = null,
        ?string $to = null,
        string $interval = '10'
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

        try {
            $content = $this->moexComponent->getContent(
                'engines/stock/markets/shares/boards/TQBR/securities/%s/candles',
                [$security],
                $query
            );
            $candles = $this->parseCandles((string)$content);
        } catch (InfrastructureExceptionInterface $e) {
            return new CandlesResult(
                success: false,
                error: $e->getMessage(),
            );
        }

        usort($candles, fn(CandleDto $a, CandleDto $b) => $a->begin <=> $b->begin);

        return new CandlesResult(
            success: true,
            candles: $candles,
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
