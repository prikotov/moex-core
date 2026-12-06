<?php

declare(strict_types=1);

namespace Moex\Core\Service\Security;

use Moex\Core\Service\Security\Dto\SecurityIndexDto;

final readonly class SecurityIndicesResult
{
    /**
     * Дата последнего расчёта индекса в ответе (самый поздний TILL). Без
     * only_actual активные записи отличаются от исключённых тем, что TILL равен asOf.
     *
     * @param array<SecurityIndexDto> $indices
     * @param array{path: string, query: array<string, scalar|null>}|null $request
     */
    public function __construct(
        public bool $success,
        public ?string $error = null,
        public array $indices = [],
        public ?array $request = null,
        public ?string $asOf = null,
    ) {
    }
}
