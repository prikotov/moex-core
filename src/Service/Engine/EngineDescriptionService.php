<?php

declare(strict_types=1);

namespace Moex\Core\Service\Engine;

use Moex\Core\Component\Moex\IssBlocks;
use Moex\Core\Component\Moex\MoexIssComponentInterface;
use Moex\Core\Service\Engine\Dto\EngineDescriptionRawDto;
use Override;

final class EngineDescriptionService implements EngineDescriptionServiceInterface
{
    public function __construct(
        private readonly MoexIssComponentInterface $moexComponent,
    ) {
    }

    #[Override]
    public function getEngineDescription(string $engine): EngineDescriptionRawDto
    {
        $content = $this->moexComponent->getContent(
            'engines/%s',
            [$engine],
            []
        );
        $context = sprintf(' (engine: %s)', $engine);

        $data = IssBlocks::decode($content ?? '', 'engine description', $context);

        return new EngineDescriptionRawDto(
            engine: IssBlocks::rows($data, 'engine', 'engine description', $context),
            timetable: IssBlocks::rows($data, 'timetable', 'engine description', $context),
            dailytable: IssBlocks::rows($data, 'dailytable', 'engine description', $context),
        );
    }
}
