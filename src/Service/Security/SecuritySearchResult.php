<?php

declare(strict_types=1);

namespace Moex\Core\Service\Security;

use Moex\Core\Service\Security\Dto\SecuritySearchDto;

final readonly class SecuritySearchResult
{
    /**
     * Число строк, которые вернул ISS (fetched), и строк после ранжирования
     * (matched): ISS ищет подстроку по SECID, имени и ISIN и не сортирует
     * по релевантности, поэтому matched может быть меньше fetched.
     *
     * @param array<SecuritySearchDto> $securities
     * @param array{path: string, query: array<string, scalar|null>}|null $request
     */
    public function __construct(
        public bool $success,
        public ?string $error = null,
        public array $securities = [],
        public ?array $request = null,
        public int $fetched = 0,
        public int $matched = 0,
    ) {
    }
}
