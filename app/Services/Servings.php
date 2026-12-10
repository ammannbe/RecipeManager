<?php

namespace App\Services;

use App\Enums\ServingsKind;
use App\Http\Middleware\SetLocale;
use App\Models\Recipe;
use Illuminate\Support\Number;

/**
 * Rules around `recipes.servings`, `servings_kind`, `serving_type` and `portions_per_batch`:
 * which serving types are fixed batch units, unit labels for the recipe page and the reasons
 * why a recipe's servings look suspicious (recipes:audit-servings, the «Check servings» filter).
 */
class Servings
{
    /**
     * Fixed batch units (owner decision): Blech, Form/Springform/Cakeform, Gugelhopf, Laib,
     * Kuchen, Zopf, Brot. "Stück" counts as portions. Used by PHP (with /iu) and by MariaDB
     * REGEXP (PCRE2, case-insensitive through the collation), so keep it plain PCRE.
     */
    public const BATCH_PATTERN = '\\b((back)?blech(e)?|(spring|cake|kasten)?form(en)?|gugelhopf(e)?|laib(e)?|kuchen|zopf|zöpfe|brot(e)?)\\b';

    /**
     * Serving types that clearly mean portions or pieces.
     */
    public const PORTION_PATTERN = '^\\s*(portion(en)?|person(en)?|pers\\.?|st(ü|u)ck(e)?|stk\\.?)\\s*$';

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
     * Audit reason codes. The first five are also covered by Recipe::scopeNeedsServingsReview().
     */
    public const REASONS = [
        'servings_missing' => 'No servings (null or 0)',
        'servings_one' => 'Portions recipe with 1 serving or less',
        'servings_large' => '20 servings or more',
        'batch_type_as_portions' => 'Batch unit (Blech, Form …) counted as portions',
        'batch_without_unit' => 'Batch recipe without a portion unit or with a portion unit',
        'batch_many_units' => 'Batch recipe with more than 4 units',
        'batch_without_portions' => 'Batch recipe without portions per unit',
        'type_variant' => 'Serving type spelled differently (stk, Stücke …)',
    ];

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
    ];

    /**
     * Suggestions for the serving type field (Filament datalist).
     *
     * @return list<string>
     */
    public static function typeSuggestions(): array
    {
        return ['Portionen', 'Personen', 'Stück', 'Blech', 'Springform', 'Gläser', 'Laib'];
    }

    public static function isBatchType(?string $type): bool
    {
        return $type !== null && preg_match('/'.self::BATCH_PATTERN.'/iu', $type) === 1;
    }

    public static function isPortionType(?string $type): bool
    {
        return $type !== null && preg_match('/'.self::PORTION_PATTERN.'/iu', $type) === 1;
    }

    /**
     * The kind a serving type implies on its own: batch for fixed batch units, otherwise null
     * (no opinion, keep what is set).
     */
    public static function kindForType(?string $type): ?ServingsKind
    {
        return self::isBatchType($type) ? ServingsKind::Batch : null;
    }

    /**
     * The unit for a count: the serving type (singular/plural for known units) or a generic
     * «Portion(en)» / «Rezeptmenge(n)».
     */
    public static function unitLabel(?string $type, ServingsKind $kind, float $count): string
    {
        $type = $type !== null ? trim($type) : '';

        if ($type === '') {
            $key = $kind === ServingsKind::Batch ? 'batch|batches' : 'serving|servings';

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

        if ($servings !== null && $servings >= self::LARGE_SERVINGS) {
            $reasons[] = 'servings_large';
        }

        if ($kind === ServingsKind::Portions && self::isBatchType($type)) {
            $reasons[] = 'batch_type_as_portions';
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
}
