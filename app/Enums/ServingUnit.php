<?php

namespace App\Enums;

/**
 * The fixed list of what `recipes.servings` counts (owner decision 2026-12: a selection, no free
 * text). Every unit implies the servings kind, so the kind always follows the unit and scaling is
 * unambiguous: portions by persons, batch units in whole units, yields only as a multiple of the
 * recipe. The keys are stable (API, MCP, JSON import/export, Shoppinglist); the German labels are
 * recipe content like the ingredient units and are not translated.
 *
 * Legacy free text (`recipes.serving_type`, kept until the approved backfill) is mapped with
 * fromText(): exact synonyms only (API, MCP, import), or fromTextLoosely() for the backfill
 * proposals, which also takes the first word («Gläser à 220 g» → jar) and marks it for review.
 */
enum ServingUnit: string
{
    // Portions (scaled by persons).
    case Portion = 'portion';
    // Batch units (scaled in whole units).
    case Tray = 'tray';
    case Springform = 'springform';
    case LoafTin = 'loaf_tin';
    case Tin = 'tin';
    case Gugelhopf = 'gugelhopf';
    case Cake = 'cake';
    case Bread = 'bread';
    case Braid = 'braid';
    // Yields (only as a multiple of the recipe).
    case Piece = 'piece';
    case Jar = 'jar';
    case Bar = 'bar';
    case Bottle = 'bottle';
    case Tub = 'tub';
    case Litre = 'litre';
    case Decilitre = 'decilitre';

    /**
     * Exact synonyms of legacy serving types (normalized: lower case, ß → ss, no trailing dot).
     * Checked as whole text by fromText() and as first word by fromTextLoosely().
     */
    private const SYNONYMS = [
        'portion' => ['portion', 'portionen', 'person', 'personen', 'pers', 'port'],
        'piece' => ['stück', 'stücke', 'stueck', 'stuck', 'stk', 'stck', 'st'],
        'jar' => ['glas', 'gläser', 'glaeser', 'glaser'],
        'bar' => ['tafel', 'tafeln'],
        'bottle' => ['flasche', 'flaschen'],
        'tub' => ['becher'],
        'litre' => ['liter', 'l', 'lt', 'litre'],
        'decilitre' => ['dl', 'deziliter'],
        'tray' => ['blech', 'bleche', 'backblech', 'backbleche'],
        'springform' => ['springform', 'springformen'],
        'loaf_tin' => ['cakeform', 'cakeformen', 'kastenform', 'kastenformen'],
        'tin' => ['form', 'formen'],
        'gugelhopf' => ['gugelhopf', 'gugelhopfe', 'gugelhupf'],
        'cake' => ['kuchen'],
        'bread' => ['brot', 'brote', 'laib', 'laibe'],
        'braid' => ['zopf', 'zöpfe', 'zoepfe'],
    ];

    /**
     * First words that only loosely mean a unit (the label changes: «24 Guetzli» → «24 Stück»).
     */
    private const LOOSE_WORDS = [
        'piece' => ['guetzli', 'plätzchen', 'keks', 'kekse', 'muffin', 'muffins', 'cupcake', 'cupcakes', 'brötchen', 'weggli', 'praline', 'pralinen', 'kugel', 'kugeln', 'riegel', 'stängel'],
        'jar' => ['gläschen', 'glässli'],
        'bottle' => ['fläschchen', 'fläschli'],
    ];

    /**
     * German singular and plural.
     *
     * @return array{0: string, 1: string}
     */
    public function labels(): array
    {
        return match ($this) {
            self::Portion => ['Portion', 'Portionen'],
            self::Piece => ['Stück', 'Stück'],
            self::Jar => ['Glas', 'Gläser'],
            self::Bar => ['Tafel', 'Tafeln'],
            self::Bottle => ['Flasche', 'Flaschen'],
            self::Tub => ['Becher', 'Becher'],
            self::Litre => ['Liter', 'Liter'],
            self::Decilitre => ['dl', 'dl'],
            self::Tray => ['Blech', 'Bleche'],
            self::Springform => ['Springform', 'Springformen'],
            self::LoafTin => ['Cakeform', 'Cakeformen'],
            self::Tin => ['Form', 'Formen'],
            self::Gugelhopf => ['Gugelhopf', 'Gugelhopfe'],
            self::Cake => ['Kuchen', 'Kuchen'],
            self::Bread => ['Brot', 'Brote'],
            self::Braid => ['Zopf', 'Zöpfe'],
        };
    }

    /**
     * «1 Blech», «2 Bleche», «0.5 Portionen».
     */
    public function label(float $count): string
    {
        return $this->labels()[$count == 1 ? 0 : 1];
    }

    /**
     * The text of the editor's select (plural, «dl» spelled out).
     */
    public function optionLabel(): string
    {
        return $this === self::Decilitre ? 'Deziliter (dl)' : $this->labels()[1];
    }

    /**
     * The kind the unit implies (the recipe's servings_kind follows it).
     */
    public function kind(): ServingsKind
    {
        return match ($this) {
            self::Portion => ServingsKind::Portions,
            self::Piece, self::Jar, self::Bar, self::Bottle, self::Tub, self::Litre, self::Decilitre => ServingsKind::Yield,
            default => ServingsKind::Batch,
        };
    }

    /**
     * How the recipe scales: `persons` (portions, any number), `whole_units` (batch, 1, 2, 3 …)
     * or `multiple` (yield, only ×½, ×1, ×2 … of the recipe, never by persons).
     */
    public function scaling(): string
    {
        return match ($this->kind()) {
            ServingsKind::Portions => 'persons',
            ServingsKind::Batch => 'whole_units',
            ServingsKind::Yield => 'multiple',
        };
    }

    /**
     * Select options grouped by kind (label of the kind => [key => plural label]).
     *
     * @return array<string, array<string, string>>
     */
    public static function groupedOptions(): array
    {
        $groups = [];

        foreach (self::cases() as $unit) {
            $groups[$unit->kind()->label()][$unit->value] = $unit->optionLabel();
        }

        return $groups;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (self $unit): array => [$unit->value => $unit->optionLabel()])
            ->all();
    }

    /**
     * The list for the API, MCP and the JSON format (keys shared with Shoppinglist).
     *
     * @return list<array{key: string, singular: string, plural: string, kind: string, scaling: string}>
     */
    public static function catalog(): array
    {
        return array_map(fn (self $unit): array => [
            'key' => $unit->value,
            'singular' => $unit->labels()[0],
            'plural' => $unit->labels()[1],
            'kind' => $unit->kind()->value,
            'scaling' => $unit->scaling(),
        ], self::cases());
    }

    /**
     * @return list<string>
     */
    public static function keys(): array
    {
        return array_column(self::cases(), 'value');
    }

    /**
     * The enum from a form state (the enum when filled from a record, a string after a change).
     */
    public static function fromState(mixed $state): ?self
    {
        return $state instanceof self ? $state : self::tryFrom((string) $state);
    }

    /**
     * A key or an exact legacy synonym («Stück», «stk.», «Personen», «Laib») → the unit; null for
     * anything else (also «Gläser à 220 g»: never drop text silently).
     */
    public static function fromText(?string $text): ?self
    {
        $normalized = self::normalize($text);

        if ($normalized === '') {
            return null;
        }

        return self::tryFrom($normalized) ?? self::bySynonym($normalized);
    }

    /**
     * For the backfill proposals: an exact synonym (`exact`) or the first word of the text
     * («Gläser (à 250g)», «Blech (18 x 27cm)», «Guetzli», `partial`, needs a review); null when
     * nothing fits («Säckli à 20 Stk.», «Würste», «Stollen»).
     *
     * @return array{0: self, 1: 'exact'|'partial'}|null
     */
    public static function fromTextLoosely(?string $text): ?array
    {
        $exact = self::fromText($text);

        if ($exact !== null) {
            return [$exact, 'exact'];
        }

        $normalized = self::normalize($text);

        if ($normalized === '' || preg_match('/^\p{L}+/u', $normalized, $match) !== 1) {
            return null;
        }

        $unit = self::bySynonym($match[0]);

        if ($unit === null) {
            foreach (self::LOOSE_WORDS as $key => $words) {
                if (in_array($match[0], $words, true)) {
                    $unit = self::from($key);
                }
            }
        }

        return $unit !== null ? [$unit, 'partial'] : null;
    }

    private static function bySynonym(string $normalized): ?self
    {
        foreach (self::SYNONYMS as $key => $synonyms) {
            if (in_array($normalized, $synonyms, true)) {
                return self::from($key);
            }
        }

        return null;
    }

    private static function normalize(?string $text): string
    {
        $text = mb_strtolower(trim((string) $text));
        $text = str_replace('ß', 'ss', $text);
        $text = (string) preg_replace('/\s+/u', ' ', $text);

        return rtrim($text, '.');
    }
}
