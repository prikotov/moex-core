<?php

declare(strict_types=1);

namespace Moex\Core\Service;

use DateTimeImmutable;
use DateTimeZone;

/**
 * Даты на стороне ISS: сервер биржи живёт по московскому времени.
 */
final class IssDate
{
    /** Сегодняшняя дата по Москве. */
    public static function today(): string
    {
        return (new DateTimeImmutable('now', new DateTimeZone('Europe/Moscow')))->format('Y-m-d');
    }

    /** Строгая дата YYYY-MM-DD; null — если строка не дата или дата невозможна (30.02). */
    public static function validate(?string $date): ?string
    {
        if ($date === null || preg_match('~^\d{4}-\d{2}-\d{2}$~', $date) !== 1) {
            return null;
        }
        $parsed = DateTimeImmutable::createFromFormat('!Y-m-d', $date);

        return $parsed === false || $parsed->format('Y-m-d') !== $date ? null : $date;
    }

    /** @param string $step шаг в формате DateTime ('+7 days') */
    public static function shift(string $date, string $step): string
    {
        return (new DateTimeImmutable($date))->modify($step)->format('Y-m-d');
    }

    public static function diffDays(string $from, string $till): int
    {
        return intdiv(
            (new DateTimeImmutable($till))->getTimestamp() - (new DateTimeImmutable($from))->getTimestamp(),
            86400
        );
    }
}
