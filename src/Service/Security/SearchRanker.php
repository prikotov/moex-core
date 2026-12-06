<?php

declare(strict_types=1);

namespace Moex\Core\Service\Security;

/**
 * Ранжирование ответа поиска ISS. Проверено живьём 2026-12-03: поиск отдаёт
 * до 100 строк без сортировки по релевантности (q=GAZP → FIXGAZP, GPBRA, GAZP),
 * параметр group ISS игнорирует, кап limit ведёт себя непредсказуемо.
 *
 * Ранг: 1 — точное совпадение SECID, 2 — префикс SECID, 3 — вхождение в имя.
 * Внутри ранга: торгующиеся, приоритет типа (акция раньше индекса и облигации),
 * короткое имя. Строки, не прошедшие ни одно правило (например, найденные
 * только по ISIN), отбрасываются.
 */
final class SearchRanker
{
    /** Приоритет типа: меньше — раньше. */
    public const TYPE_PRIORITY = [
        'common_share' => 0,
        'preferred_share' => 1,
        'stock_shares' => 1,
        'etf' => 2,
        'fond' => 2,
        'exchange_bond' => 3,
        'corporate_bond' => 3,
        'ofz_bond' => 3,
        'bond' => 3,
        'stock_index_pf' => 4,
        'stock_index_if' => 4,
        'stock_index' => 4,
        'index' => 4,
        'currency' => 5,
        'futures' => 5,
        'option' => 5,
    ];

    /**
     * @param array<int, array<string, mixed>> $rows строки блока securities
     * @param string $query запрос как ввёл пользователь
     * @return array<int, array<string, mixed>> строки с полями rank и match, по рангу
     */
    public static function rank(array $rows, string $query): array
    {
        $needle = mb_strtolower(trim($query), 'UTF-8');
        $out = [];
        foreach ($rows as $row) {
            $secid = mb_strtolower((string)($row['secid'] ?? ''), 'UTF-8');
            $name = mb_strtolower((string)($row['name'] ?? ''), 'UTF-8');
            $shortName = mb_strtolower((string)($row['shortname'] ?? ''), 'UTF-8');
            if ($needle !== '' && $secid === $needle) {
                $rank = 1;
                $match = 'secid';
            } elseif ($needle !== '' && str_starts_with($secid, $needle)) {
                $rank = 2;
                $match = 'secid-prefix';
            } elseif ($needle !== '' && (str_contains($name, $needle) || str_contains($shortName, $needle))) {
                $rank = 3;
                $match = 'name';
            } else {
                continue;
            }
            $row['rank'] = $rank;
            $row['match'] = $match;
            $row['_order'] = [
                $rank,
                -((int)($row['is_traded'] ?? 0)),
                self::TYPE_PRIORITY[(string)($row['type'] ?? '')] ?? 9,
                mb_strlen((string)($row['name'] ?? ''), 'UTF-8'),
            ];
            $out[] = $row;
        }
        usort($out, static fn(array $a, array $b): int => $a['_order'] <=> $b['_order']);
        foreach ($out as &$r) {
            unset($r['_order']);
        }
        unset($r);

        return $out;
    }
}
