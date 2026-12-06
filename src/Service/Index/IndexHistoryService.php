<?php

declare(strict_types=1);

namespace Moex\Core\Service\Index;

use InvalidArgumentException;
use Moex\Core\Component\Moex\IssBlocks;
use Moex\Core\Component\Moex\MoexIssComponentInterface;
use Moex\Core\Service\Index\Dto\IndexHistoryDatesRawDto;
use Moex\Core\Service\Index\Dto\IndexHistoryPageRawDto;
use Override;

final class IndexHistoryService implements IndexHistoryServiceInterface
{
    private const DATES_PATH = 'history/engines/%s/markets/%s/boards/%s/securities/%s/dates';
    private const HISTORY_PATH = 'history/engines/%s/markets/%s/boards/%s/securities/%s';

    private const DATES_RESPONSE = 'index history dates';
    private const PAGE_RESPONSE = 'index history page';

    public function __construct(
        private readonly MoexIssComponentInterface $moexComponent,
    ) {
    }

    #[Override]
    public function getIndexHistoryDates(
        string $security,
        string $board,
        string $engine = 'stock',
        string $market = 'index'
    ): IndexHistoryDatesRawDto {
        $urlData = [$engine, $market, $board, $security];
        $context = sprintf(' (security: %s, board: %s)', $security, $board);

        $content = $this->moexComponent->getContent(
            self::DATES_PATH,
            $urlData,
            []
        );
        $data = IssBlocks::decode($content ?? '', self::DATES_RESPONSE, $context);

        return new IndexHistoryDatesRawDto(
            dates: IssBlocks::rows($data, 'dates', self::DATES_RESPONSE, $context),
            request: ['path' => sprintf(self::DATES_PATH, ...$urlData), 'query' => []],
        );
    }

    #[Override]
    public function getIndexHistoryPage(
        string $security,
        string $board,
        ?string $from = null,
        int $start = 0,
        string $engine = 'stock',
        string $market = 'index'
    ): IndexHistoryPageRawDto {
        if ($start < 0) {
            throw new InvalidArgumentException(
                sprintf('Index history page start must be non-negative, %d given', $start)
            );
        }

        $urlData = [$engine, $market, $board, $security];
        $query = [];
        if ($from !== null) {
            $query['from'] = $from;
        }
        $query['start'] = $start;
        $context = sprintf(' (security: %s, board: %s)', $security, $board);

        $content = $this->moexComponent->getContent(
            self::HISTORY_PATH,
            $urlData,
            $query
        );
        $data = IssBlocks::decode($content ?? '', self::PAGE_RESPONSE, $context);

        return new IndexHistoryPageRawDto(
            history: IssBlocks::rows($data, 'history', self::PAGE_RESPONSE, $context),
            cursor: IssBlocks::rows($data, 'history.cursor', self::PAGE_RESPONSE, $context),
            request: ['path' => sprintf(self::HISTORY_PATH, ...$urlData), 'query' => $query],
        );
    }
}
