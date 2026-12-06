<?php

declare(strict_types=1);

namespace Moex\Core\Component\Moex;

/**
 * Сборка URL запроса к ISS. Правила проверены живьём 2026-12-03 и 2026-12-06:
 * суффикс .json обязателен (без него ISS отдаёт XML), iss.meta=off убирает блок
 * метаданных, iss.json=extended отдаёт строки блоков объектами, а не columns/data.
 */
final class IssUrl
{
    public const DEFAULT_BASE_URL = 'https://iss.moex.com/iss';
    public const JSON = 'extended';
    public const META = 'off';

    /**
     * @param array<int, string> $urlData значения для плейсхолдеров %s в пути
     * @param array<string, scalar|null> $query параметры запроса без iss.*
     */
    public static function build(string $baseUrl, string $path, array $urlData, array $query): string
    {
        $path = $urlData === [] ? $path : sprintf($path, ...$urlData);
        $query['iss.json'] = self::JSON;
        $query['iss.meta'] = self::META;

        return rtrim($baseUrl, '/') . '/' . ltrim($path, '/') . '.json?' . http_build_query($query);
    }
}
