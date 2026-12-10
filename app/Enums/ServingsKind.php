<?php

namespace App\Enums;

/**
 * What `recipes.servings` counts: portions (also pieces such as "Stück", scaled freely) or
 * whole batch units (Blech, Springform, Laib …), scaled in whole units only.
 */
enum ServingsKind: string
{
    case Portions = 'portions';
    case Batch = 'batch';

    public function label(): string
    {
        return match ($this) {
            ServingsKind::Portions => __('Portions (scalable)'),
            ServingsKind::Batch => __('Whole units (tray, tin, loaf …)'),
        };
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
}
