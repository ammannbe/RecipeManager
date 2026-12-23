<?php

namespace App\Services;

use App\Enums\ServingsKind;
use App\Http\Middleware\SetLocale;
use App\Models\Recipe;
use Illuminate\Support\Number;

/**
 * Rules around `recipes.servings`, `servings_kind`, `serving_type` and `portions_per_batch`:
 * which serving types are fixed batch units or yields, unit labels for the recipe page and the
 * reasons why a recipe's servings look suspicious (recipes:audit-servings, the «Check servings» filter).
 */
class Servings
{
    /**
     * Fixed batch units (owner decision): Blech, Form/Springform/Cakeform, Gugelhopf, Laib,
     * Kuchen, Zopf, Brot. Used by PHP (with /iu) and by MariaDB REGEXP (PCRE2, case-insensitive
     * through the collation), so keep it plain PCRE. Checked before YIELD_PATTERN.
     */
    public const BATCH_PATTERN = '\\b((back)?blech(e)?|(spring|cake|kasten)?form(en)?|gugelhopf(e)?|laib(e)?|kuchen|zopf|zöpfe|brot(e)?)\\b';

    /**
     * Yields (owner decision 2026-12): what one batch makes in pieces, jars, bars, bottles or
     * volumes/weights (Stück, Gläser, Tafeln, Liter, Guetzli …). Never scaled by persons.
     * PHP only (with /iu); a type that also names portions or persons is no yield.
     */
    public const YIELD_PATTERN = '\\b(st(ü|u)ck(e)?|stk\\.?|stck\\.?|gl(ä|a)s|gl(ä|a)ser|glaeser|tafel(n)?|riegel|flasche(n)?|fl(ä|a)schchen|fl(ä|a)schli|dose(n)?|becher|kugel(n)?|guetzli|pl(ä|a)tzchen|keks(e)?|muffin(s)?|cupcake(s)?|br(ö|o)tchen|weggli|praline(n)?|s(ä|a)ckli|liter|l|dl|ml|kg|g|gramm)\\b';

    /**
     * Serving types that clearly mean portions or pieces.
     */
    public const PORTION_PATTERN = '^\\s*(portion(en)?|person(en)?|pers\\.?|st(ü|u)ck(e)?|stk\\.?)\\s*$';

    /**
     * Serving types that mean portions or persons (no pieces). Also used as MariaDB REGEXP.
     */
    public const PERSONS_PATTERN = '^\\s*(portion(en)?|person(en)?|pers\\.?)\\s*$';

    /**
     * A yield type naming portions or persons as well («Portionen à 200 g») is no yield.
     */
    private const PERSONS_WORD_PATTERN = '\\b(portion(en)?|person(en)?|pers)\\b';

    /**
     * Below this, portions are suspicious (1 is often a placeholder); from this on, any kind is.
     */
    public const MIN_PORTIONS = 1;

    public const MAX_SERVINGS = 999;

    public const LARGE_SERVINGS = 20;

    /**
     * Batch units with more units than this are suspicious (4 trays of brownies).
     */
    public const MAX_BATCH_UNITS = 4;

    /**
     * Audit reason codes. REVIEW_REASONS are also covered by Recipe::scopeNeedsServingsReview().
     */
    public const REASONS = [
        'servings_missing' => 'No servings (null or 0)',
        'servings_one' => 'Portions recipe with 1 serving or less',
        'servings_large' => '20 servings or more (not for yields)',
        'batch_type_as_portions' => 'Batch unit (Blech, Form …) counted as portions',
        'batch_without_unit' => 'Batch recipe without a portion unit or with a portion unit',
        'yield_without_unit' => 'Yield recipe without a unit or with portions/persons as unit',
        'yield_type_as_portions' => 'Yield unit (Stück, Gläser, Tafeln, Liter …) counted as portions',
        'batch_many_units' => 'Batch recipe with more than 4 units',
        'batch_without_portions' => 'Batch recipe without portions per unit',
        'type_variant' => 'Serving type spelled differently (stk, Stücke …)',
    ];

    /**
     * Reasons the «Check servings» filter shows (unless the servings were confirmed).
     */
    public const REVIEW_REASONS = ['servings_missing', 'servings_one', 'servings_large', 'batch_type_as_portions', 'batch_without_unit', 'yield_without_unit'];

    /**
     * Reasons recipes:audit-servings --proposals turns into kind changes for recipes:apply-servings.
     */
    public const KIND_REASONS = ['batch_type_as_portions', 'yield_type_as_portions'];

    /**
     * Singular => plural of common units, so «2 Bleche» and «1 Portion» read naturally.
     * Other serving types are shown as entered.
     */
    private const PLURALS = [
        'Portion' => 'Portionen',
        'Person' => 'Personen',
        'Blech' => 'Bleche',
        'Backblech' => 'Backbleche',
        'Form' => 'Formen',
        'Springform' => 'Springformen',
        'Cakeform' => 'Cakeformen',
        'Kastenform' => 'Kastenformen',
        'Gugelhopf' => 'Gugelhopfe',
        'Laib' => 'Laibe',
        'Kuchen' => 'Kuchen',
        'Zopf' => 'Zöpfe',
        'Brot' => 'Brote',
        'Glas' => 'Gläser',
        'Tafel' => 'Tafeln',
        'Flasche' => 'Flaschen',
        'Dose' => 'Dosen',
        'Kugel' => 'Kugeln',
    ];

    /**
     * Suggestions for the serving type field (Filament datalist).
     *
     * @return list<string>
     */
    public static function typeSuggestions(): array
    {
        return ['Portionen', 'Personen', 'Stück', 'Blech', 'Springform', 'Gläser', 'Tafeln', 'Liter', 'Laib'];
    }

    public static function isBatchType(?string $type): bool
    {
        return $type !== null && preg_match('/'.self::BATCH_PATTERN.'/iu', $type) === 1;
    }

    /**
     * A yield unit (Stück, Gläser, Tafeln, Liter …) that is neither a batch unit nor names
     * portions or persons.
     */
    public static function isYieldType(?string $type): bool
    {
        return $type !== null
            && ! self::isBatchType($type)
            && preg_match('/'.self::YIELD_PATTERN.'/iu', $type) === 1
            && preg_match('/'.self::PERSONS_WORD_PATTERN.'/iu', $type) !== 1;
    }

    public static function isPortionType(?string $type): bool
    {
        return $type !== null && preg_match('/'.self::PORTION_PATTERN.'/iu', $type) === 1;
    }

    public static function isPersonsType(?string $type): bool
    {
        return $type !== null && preg_match('/'.self::PERSONS_PATTERN.'/iu', $type) === 1;
    }

    /**
     * The kind a serving type implies on its own: batch for fixed batch units, yield for pieces,
     * jars, bars, litres …, otherwise null (no opinion, keep what is set).
     */
    public static function kindForType(?string $type): ?ServingsKind
    {
        return match (true) {
            self::isBatchType($type) => ServingsKind::Batch,
            self::isYieldType($type) => ServingsKind::Yield,
            default => null,
        };
    }

    /**
     * The kind after the serving type changed: a batch type always makes a batch recipe, a yield
     * type turns a portions recipe into a yield (a batch or yield chosen by hand stays).
     */
    public static function kindAfterTypeChange(?string $type, ?ServingsKind $current): ?ServingsKind
    {
        $implied = self::kindForType($type);

        return match (true) {
            $implied === ServingsKind::Batch => ServingsKind::Batch,
            $implied === ServingsKind::Yield && ($current ?? ServingsKind::Portions) === ServingsKind::Portions => ServingsKind::Yield,
            default => $current,
        };
    }

    /**
     * The unit for a count: the serving type (singular/plural for known units) or a generic
     * «Portion(en)» / «Rezeptmenge(n)».
     */
    public static function unitLabel(?string $type, ServingsKind $kind, float $count): string
    {
        $type = $type !== null ? trim($type) : '';

        if ($type === '') {
            $key = match ($kind) {
                ServingsKind::Batch => 'batch|batches',
                ServingsKind::Yield => 'piece|pieces',
                ServingsKind::Portions => 'serving|servings',
            };

            return trans_choice($key, $count);
        }

        foreach (self::PLURALS as $singular => $plural) {
            if (mb_strtolower($type) === mb_strtolower($singular) || mb_strtolower($type) === mb_strtolower($plural)) {
                return $count == 1 ? $singular : $plural;
            }
        }

        return $type;
    }

    /**
     * «4 Portionen», «1 Blech», «12 Stück».
     */
    public static function label(Recipe $recipe, ?float $count = null, ?string $locale = null): ?string
    {
        $count ??= $recipe->servings;

        if ($count === null || $count <= 0) {
            return null;
        }

        $number = (string) Number::format($count, maxPrecision: 2, locale: $locale ?? SetLocale::numberLocale());

        return $number.' '.self::unitLabel($recipe->serving_type, $recipe->servings_kind ?? ServingsKind::Portions, $count);
    }

    /**
     * Reason codes (keys of REASONS) why the servings of a recipe look suspicious.
     *
     * @return list<string>
     */
    public static function reasons(Recipe $recipe): array
    {
        $servings = $recipe->servings;
        $kind = $recipe->servings_kind ?? ServingsKind::Portions;
        $type = $recipe->serving_type;
        $reasons = [];

        if ($servings === null || $servings <= 0) {
            $reasons[] = 'servings_missing';
        } elseif ($kind === ServingsKind::Portions && $servings <= self::MIN_PORTIONS) {
            $reasons[] = 'servings_one';
        }

        // 46 Stück Guetzli or 30 Gläser are fine.
        if ($servings !== null && $servings >= self::LARGE_SERVINGS && $kind !== ServingsKind::Yield) {
            $reasons[] = 'servings_large';
        }

        if ($kind === ServingsKind::Portions && self::isBatchType($type)) {
            $reasons[] = 'batch_type_as_portions';
        }

        if ($kind === ServingsKind::Portions && self::isYieldType($type)) {
            $reasons[] = 'yield_type_as_portions';
        }

        if ($kind === ServingsKind::Yield && ($type === null || trim($type) === '' || self::isPersonsType($type))) {
            $reasons[] = 'yield_without_unit';
        }

        if ($kind === ServingsKind::Batch) {
            if ($type === null || trim($type) === '' || self::isPortionType($type)) {
                $reasons[] = 'batch_without_unit';
            }

            if ($servings !== null && $servings > self::MAX_BATCH_UNITS) {
                $reasons[] = 'batch_many_units';
            }

            if ($recipe->portions_per_batch === null) {
                $reasons[] = 'batch_without_portions';
            }
        }

        if ($type !== null && self::isPortionType($type) && ! in_array(trim($type), ['Portion', 'Portionen', 'Person', 'Personen', 'Stück'], true)) {
            $reasons[] = 'type_variant';
        }

        return $reasons;
    }

    /**
     * Whether the «Check servings» filter lists the recipe (PHP mirror of
     * Recipe::scopeNeedsServingsReview()): a review reason and not confirmed since.
     */
    public static function needsReview(Recipe $recipe): bool
    {
        return $recipe->servings_checked_at === null
            && array_intersect(self::reasons($recipe), self::REVIEW_REASONS) !== [];
    }

    /**
     * The proposal for recipes:apply-servings that sets the kind a serving type implies (batch
     * or yield), with every before value so it only applies to an unchanged recipe; null when
     * the type implies nothing else.
     *
     * @return array{id: int, name: string, url: string, servings_before: int|float|null, servings_after: int|float|null, kind_before: string, kind_after: string, type_before: ?string, portions_per_batch_before: int|float|null, reason: string}|null
     */
    public static function kindProposal(Recipe $recipe): ?array
    {
        $kind = $recipe->servings_kind ?? ServingsKind::Portions;
        $implied = self::kindForType($recipe->serving_type);

        if ($kind !== ServingsKind::Portions || $implied === null) {
            return null;
        }

        $servings = self::number($recipe->servings);

        return [
            'id' => $recipe->id,
            'name' => $recipe->name,
            'url' => route('recipes.show', $recipe),
            'servings_before' => $servings,
            'servings_after' => $servings,
            'kind_before' => $kind->value,
            'kind_after' => $implied->value,
            'type_before' => $recipe->serving_type,
            'portions_per_batch_before' => self::number($recipe->portions_per_batch),
            'reason' => $implied === ServingsKind::Batch ? 'batch_type_as_portions' : 'yield_type_as_portions',
        ];
    }

    /**
     * 4.0 → 4, 1.5 stays (JSON and table output).
     */
    public static function number(?float $value): int|float|null
    {
        return $value === null ? null : (floor($value) === $value ? (int) $value : $value);
    }
}
