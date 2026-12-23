<?php

namespace App\Enums;

/**
 * What `recipes.servings` counts: portions (scaled by the number of persons), whole batch units
 * (Blech, Springform, Laib …, scaled in whole units only) or a yield (Stück, Gläser, Tafeln,
 * Liter …: what one batch makes, never scaled by persons, only as a multiple of the batch).
 */
enum ServingsKind: string
{
    case Portions = 'portions';
    case Batch = 'batch';
    case Yield = 'yield';

    public function label(): string
    {
        return match ($this) {
            ServingsKind::Portions => __('Portions (scalable)'),
            ServingsKind::Batch => __('Whole units (tray, tin, loaf …)'),
            ServingsKind::Yield => __('Yield (pieces, jars, litres …)'),
        };
    }

    /**
     * Whether a planner may scale the recipe to a number of persons (portions only).
     */
    public function scalesWithPersons(): bool
    {
        return $this === ServingsKind::Portions;
    }

    /**
     * @return array<string, string>
     */
    public static function options(): array
    {
        return collect(self::cases())
            ->mapWithKeys(fn (ServingsKind $kind): array => [$kind->value => $kind->label()])
            ->all();
    }

    /**
     * The enum from a form state (the enum when filled from a record, a string after a change).
     */
    public static function fromState(mixed $state): ?self
    {
        return $state instanceof self ? $state : self::tryFrom((string) $state);
    }
}
