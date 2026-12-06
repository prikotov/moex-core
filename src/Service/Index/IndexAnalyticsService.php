<?php

declare(strict_types=1);

namespace Moex\Core\Service\Index;

use Moex\Core\Component\Moex\IssBlocks;
use Moex\Core\Component\Moex\MoexIssComponentInterface;
use Moex\Core\Service\Index\Dto\IndexAnalyticsCompositionRawDto;
use Moex\Core\Service\Index\Dto\IndexAnalyticsListRawDto;
use Override;

final class IndexAnalyticsService implements IndexAnalyticsServiceInterface
{
    private const LIST_PATH = 'statistics/engines/stock/markets/index/analytics';
    private const COMPOSITION_PATH = 'statistics/engines/stock/markets/index/analytics/%s';

    public function __construct(
        private readonly MoexIssComponentInterface $moexComponent,
    ) {
    }

    #[Override]
    public function getIndexAnalyticsList(): IndexAnalyticsListRawDto
    {
        $content = $this->moexComponent->getContent(
            self::LIST_PATH,
            [],
            []
        );

        $data = IssBlocks::decode($content ?? '', 'index analytics list');

        return new IndexAnalyticsListRawDto(
            indices: IssBlocks::rows($data, 'indices', 'index analytics'),
        );
    }

    #[Override]
    public function getIndexAnalyticsComposition(string $index): IndexAnalyticsCompositionRawDto
    {
        $content = $this->moexComponent->getContent(
            self::COMPOSITION_PATH,
            [$index],
            []
        );
        $context = sprintf(' (index: %s)', $index);

        $data = IssBlocks::decode($content ?? '', 'index analytics composition', $context);

        return new IndexAnalyticsCompositionRawDto(
            analytics: IssBlocks::rows($data, 'analytics', 'index analytics', $context),
        );
    }
}
