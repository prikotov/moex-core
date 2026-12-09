<?php

declare(strict_types=1);

namespace Moex\Core\Component\Moex;

use JsonException;
use Moex\Core\Exception\InfrastructureException;

/**
 * Общий разбор ответа ISS в extended-виде: [{charsetinfo}, {блок: [строки]}, ...].
 * Декодирует JSON и находит блок строк; строки возвращаются как есть, без кастов.
 */
final class IssBlocks
{
    /**
     * @param string $response название ответа, входит в тексты исключений
     * @param string $context уточнение запроса, например " (index: IMOEX)"; входит в тексты исключений
     *
     * @return array<array-key, mixed>
     */
    public static function decode(string $content, string $response, string $context = ''): array
    {
        try {
            $data = json_decode($content, true, 512, JSON_THROW_ON_ERROR);
        } catch (JsonException $e) {
            throw new InfrastructureException(
                sprintf(
                    'Failed to decode MOEX ISS %s response%s: %s',
                    $response,
                    $context,
                    $e->getMessage()
                ),
                previous: $e
            );
        }

        if (!is_array($data)) {
            throw new InfrastructureException(sprintf(
                'MOEX ISS %s response is not an array%s',
                $response,
                $context
            ));
        }

        return $data;
    }

    /**
     * @param array<array-key, mixed> $data
     * @param string $response название ответа, входит в тексты исключений
     * @param string $context уточнение запроса; входит в тексты исключений
     *
     * @return list<array<string, null|scalar>>
     */
    public static function rows(array $data, string $blockName, string $response, string $context = ''): array
    {
        $rows = self::tryRows($data, $blockName, $response, $context);
        if ($rows === null) {
            throw new InfrastructureException(sprintf(
                'Block "%s" not found in MOEX ISS %s response%s',
                $blockName,
                $response,
                $context
            ));
        }

        return $rows;
    }

    /**
     * Строки необязательного блока: null — блока нет в ответе, [] — блок есть и пуст.
     * Блок, который есть, но не является массивом, — ошибка ответа, как в rows().
     *
     * @param array<array-key, mixed> $data
     * @param string $response название ответа, входит в тексты исключений
     * @param string $context уточнение запроса; входит в тексты исключений
     *
     * @return list<array<string, null|scalar>>|null
     */
    public static function tryRows(array $data, string $blockName, string $response, string $context = ''): ?array
    {
        foreach ($data as $element) {
            if (!is_array($element) || !array_key_exists($blockName, $element)) {
                continue;
            }

            $rows = $element[$blockName];

            if (!is_array($rows)) {
                throw new InfrastructureException(sprintf(
                    'Block "%s" is not a list of rows in MOEX ISS %s response%s',
                    $blockName,
                    $response,
                    $context
                ));
            }

            /** @var list<array<string, null|scalar>> $rows */
            return $rows;
        }

        return null;
    }
}
