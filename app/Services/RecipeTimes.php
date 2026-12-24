<?php

namespace App\Services;

use App\Models\Recipe;
use Carbon\CarbonInterface;

/**
 * The three recipe times in minutes (owner decision 2026-12: single values, no ranges):
 * `prep_minutes` (active preparation, «Vorbereiten»), `cook_minutes` (active cooking, «Kochen»),
 * `wait_minutes` (rest, bake unattended, chill, marinate, «Wartezeit»). `preparation_time` stays
 * the total («Zubereitungszeit», time column H:i, so at most 23:59): it defaults to the sum of the
 * parts when it is empty (Recipe::booted()) and can be overridden (parallel phases). Existing
 * recipes got their total also as `cook_minutes` (migration 2026_12_24_100100). A sum above 23:59
 * is not stored; totalMinutes() still shows it.
 */
class RecipeTimes
{
    public const FIELDS = ['prep_minutes', 'cook_minutes', 'wait_minutes'];

    /**
     * One week: enough for marinating or curing, guards against typos.
     */
    public const MAX_MINUTES = 10080;

    /**
     * The largest total the time column takes (23:59).
     */
    public const MAX_STORED_TOTAL = 1439;

    /**
     * The sum of the given parts, null when none is given.
     */
    public static function sum(?int ...$parts): ?int
    {
        $given = array_filter($parts, fn (?int $part): bool => $part !== null);

        return $given === [] ? null : array_sum($given);
    }

    public static function partsSum(Recipe $recipe): ?int
    {
        return self::sum($recipe->prep_minutes, $recipe->cook_minutes, $recipe->wait_minutes);
    }

    /**
     * The total in minutes: the stored total, otherwise the sum of the parts.
     */
    public static function totalMinutes(Recipe $recipe): ?int
    {
        return self::minutesFromTime($recipe->preparation_time) ?? self::partsSum($recipe);
    }

    /**
     * Minutes of a time value (Carbon from the cast, «01:30» or «01:30:00» from a form or JSON).
     */
    public static function minutesFromTime(mixed $time): ?int
    {
        if ($time instanceof CarbonInterface) {
            return $time->hour * 60 + $time->minute;
        }

        if (is_string($time) && preg_match('/^(\d{1,2}):(\d{2})(:\d{2})?$/', trim($time), $match) === 1) {
            return (int) $match[1] * 60 + (int) $match[2];
        }

        return null;
    }

    /**
     * «HH:MM» for the time column, null above 23:59.
     */
    public static function toTime(?int $minutes): ?string
    {
        if ($minutes === null || $minutes < 0 || $minutes > self::MAX_STORED_TOTAL) {
            return null;
        }

        return sprintf('%02d:%02d', intdiv($minutes, 60), $minutes % 60);
    }

    /**
     * «45 Min.», «2 Std.», «1 Std. 30 Min.» (also above 24 hours: «26 Std.»).
     */
    public static function format(?int $minutes): ?string
    {
        if ($minutes === null) {
            return null;
        }

        $hours = intdiv($minutes, 60);
        $rest = $minutes % 60;

        return match (true) {
            $hours === 0 => __(':minutes min', ['minutes' => $rest]),
            $rest === 0 => __(':hours h', ['hours' => $hours]),
            default => __(':hours h :minutes min', ['hours' => $hours, 'minutes' => $rest]),
        };
    }

    /**
     * The parts and the total for display: label => formatted, only the ones that are set.
     *
     * @return array<string, string>
     */
    public static function display(Recipe $recipe): array
    {
        $rows = [
            __('Prep time') => self::format($recipe->prep_minutes),
            __('Cooking') => self::format($recipe->cook_minutes),
            __('Waiting time') => self::format($recipe->wait_minutes),
            __('Total') => self::format(self::totalMinutes($recipe)),
        ];

        return array_filter($rows, fn (?string $value): bool => $value !== null);
    }

    /**
     * Minutes of an ISO 8601 duration as schema.org uses it (PT1H30M, P0DT0H45M, PT90M, P1D).
     */
    public static function fromIso8601(mixed $duration): ?int
    {
        if (! is_string($duration) || preg_match('/^P(?:(\d+(?:[.,]\d+)?)W)?(?:(\d+(?:[.,]\d+)?)D)?(?:T(?:(\d+(?:[.,]\d+)?)H)?(?:(\d+(?:[.,]\d+)?)M)?(?:(\d+(?:[.,]\d+)?)S)?)?$/i', trim($duration), $match) !== 1) {
            return null;
        }

        $number = fn (int $index): float => (float) str_replace(',', '.', $match[$index] ?? '0');
        $minutes = $number(1) * 10080 + $number(2) * 1440 + $number(3) * 60 + $number(4) + $number(5) / 60;

        return trim($duration, 'PTpt') === '' ? null : (int) round($minutes);
    }

    /**
     * The times of a schema.org Recipe (decoded JSON-LD: an object, a list or an @graph):
     * prepTime → prep_minutes, cookTime → cook_minutes, totalTime → preparation_time, and the
     * waiting time = total − prep − cook when that is positive. Only keys the page gives.
     *
     * @return array{prep_minutes?: int, cook_minutes?: int, wait_minutes?: int, preparation_time?: string}
     */
    public static function fromSchemaOrg(mixed $jsonLd): array
    {
        $recipe = self::findRecipe($jsonLd);

        if ($recipe === null) {
            return [];
        }

        $prep = self::fromIso8601($recipe['prepTime'] ?? null);
        $cook = self::fromIso8601($recipe['cookTime'] ?? null);
        $total = self::fromIso8601($recipe['totalTime'] ?? null);
        $times = [];

        if ($prep !== null && $prep <= self::MAX_MINUTES) {
            $times['prep_minutes'] = $prep;
        }

        if ($cook !== null && $cook <= self::MAX_MINUTES) {
            $times['cook_minutes'] = $cook;
        }

        if ($total !== null && $total > 0) {
            $wait = $total - ($prep ?? 0) - ($cook ?? 0);

            if (($prep !== null || $cook !== null) && $wait > 0 && $wait <= self::MAX_MINUTES) {
                $times['wait_minutes'] = $wait;
            }

            if (($time = self::toTime($total)) !== null) {
                $times['preparation_time'] = $time;
            }
        }

        return $times;
    }

    /**
     * @return array<string, mixed>|null
     */
    private static function findRecipe(mixed $node, int $depth = 0): ?array
    {
        if (! is_array($node) || $depth > 5) {
            return null;
        }

        $type = $node['@type'] ?? null;

        if ((is_string($type) && strcasecmp($type, 'Recipe') === 0) || (is_array($type) && in_array('Recipe', $type, true))) {
            return $node;
        }

        foreach (array_is_list($node) ? $node : ($node['@graph'] ?? []) as $child) {
            if (($found = self::findRecipe($child, $depth + 1)) !== null) {
                return $found;
            }
        }

        return null;
    }
}
