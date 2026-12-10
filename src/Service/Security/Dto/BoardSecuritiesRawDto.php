<?php

declare(strict_types=1);

namespace Moex\Core\Service\Security\Dto;

/**
 * Сырая строка блока ответа ISS engines/{engine}/markets/{market}/boards/{board}/securities/{security}
 * (securities, marketdata, marketdata_yields, dataversion): строка передаётся как есть — без кастов,
 * без выбора колонок, ключи в исходном регистре ISS.
 */
final readonly class BoardSecuritiesRawDto
{
    /**
     * Имена secid/boardid — по legacy-контракту.
     *
     * @param array<string, null|scalar> $fields строка блока как есть: имя колонки ISS => значение
     * @param null|string $secid поле SECID строки (ключ в регистре ISS); ключа нет или значение null — null, не ''
     * @param null|string $boardid поле BOARDID строки (ключ в регистре ISS); ключа нет или значение null — null, не ''
     */
    public function __construct(
        public array $fields,
        public ?string $secid,
        public ?string $boardid,
    ) {
    }
}
