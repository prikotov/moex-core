<?php

declare(strict_types=1);

namespace Moex\Core\Service\Security;

use Moex\Core\Service\Security\Dto\BoardSecuritiesRawDto;

final readonly class BoardSecuritiesRawResult
{
    /**
     * @param array{path: string, query: array<string, scalar|null>}|null $request путь
     *        engines/{engine}/markets/{market}/boards/{board}/securities/{security} и пустой query: без iss.only
     *        и *.columns (iss.json=extended&iss.meta=off добавляет транспорт, на состав колонок не влияет)
     * @param list<BoardSecuritiesRawDto> $securities строки блока securities в порядке ISS;
     *        блока нет или он битый — success=false
     * @param list<BoardSecuritiesRawDto> $marketdata строки блока marketdata в порядке ISS;
     *        блока нет или он битый — success=false
     * @param list<BoardSecuritiesRawDto> $marketdataYields строки блока marketdata_yields в порядке ISS; блока нет — []
     * @param bool $marketdataYieldsPresent блок marketdata_yields есть в ответе, даже если пуст
     * @param list<BoardSecuritiesRawDto> $dataversion строки блока dataversion в порядке ISS; блока нет — []
     * @param bool $dataversionPresent блок dataversion есть в ответе, даже если пуст
     */
    public function __construct(
        public bool $success,
        public ?string $error = null,
        public ?array $request = null,
        public array $securities = [],
        public array $marketdata = [],
        public array $marketdataYields = [],
        public bool $marketdataYieldsPresent = false,
        public array $dataversion = [],
        public bool $dataversionPresent = false,
    ) {
    }
}
