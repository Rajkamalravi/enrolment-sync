<?php

declare(strict_types=1);

namespace App\Core;

use DateTimeImmutable;
use DateTimeZone;

final class LocalDateTimeParser
{
    private const TIMEZONE = 'Pacific/Auckland';

    public static function parseToUtc(string $value): ?DateTimeImmutable
    {
        $value = trim($value);

        if (!preg_match(
            '/^(\d{4}-\d{2}-\d{2})T(\d{2}:\d{2}:\d{2})(?:\.(\d{1,6}))?$/',
            $value,
            $matches
        )) {
            return null;
        }

        $localValue = $matches[1] . 'T' . $matches[2];
        $fraction = str_pad($matches[3] ?? '', 6, '0');

        $utc = new DateTimeZone('UTC');
        $timezone = new DateTimeZone(self::TIMEZONE);

        // Treat the local date/time components as a UTC wall-clock value.
        $wallClock = DateTimeImmutable::createFromFormat(
            '!Y-m-d\TH:i:s',
            $localValue,
            $utc
        );

        if ($wallClock === false) {
            return null;
        }

        $errors = DateTimeImmutable::getLastErrors();

        if ($errors !== false &&
            ($errors['warning_count'] > 0 || $errors['error_count'] > 0)
        ) {
            return null;
        }

        if ($wallClock->format('Y-m-d\TH:i:s') !== $localValue) {
            return null;
        }

        $wallTimestamp = $wallClock->getTimestamp();

        // Find all timezone offsets around this local date.
        $transitions = $timezone->getTransitions(
            $wallTimestamp - 259200,
            $wallTimestamp + 259200
        );

        if ($transitions === false) {
            return null;
        }

        $offsets = [];

        foreach ($transitions as $transition) {
            $offsets[$transition['offset']] = true;
        }

        $matches = [];

        foreach (array_keys($offsets) as $offset) {
            $candidateTimestamp = $wallTimestamp - $offset;

            $candidate = (new DateTimeImmutable('@' . $candidateTimestamp))
                ->setTimezone($timezone);

            if ($candidate->format('Y-m-d\TH:i:s') === $localValue) {
                $matches[] = $candidateTimestamp;
            }
        }

        // Zero matches: invalid or nonexistent local time.
        // More than one: ambiguous local time during a DST transition.
        if (count($matches) !== 1) {
            return null;
        }

        $result = new DateTimeImmutable('@' . $matches[0]);

        if ($fraction !== '000000') {
            $result = $result->modify('+' . (int) $fraction . ' microseconds');
        }

        return $result->setTimezone($utc);
    }
}
