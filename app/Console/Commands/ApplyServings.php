<?php

namespace App\Console\Commands;

use App\Enums\ServingsKind;
use App\Enums\ServingUnit;
use App\Models\Recipe;
use App\Models\RecipeServingsChange;
use App\Services\RecipeImport\RecipeJsonSchema;
use App\Services\Servings;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Applies a reviewed servings proposals file (JSON array of {id, servings_before, servings_after,
 * kind_after?, type_after?, unit_after?, portions_per_batch_after?, reason}; optional kind_before,
 * type_before, unit_before, portions_per_batch_before are checked too). A unit sets the kind
 * (kind_after may only agree with it). A proposal only applies while the recipe still has
 * the `before` values; trashed recipes are skipped. Every applied change is logged in
 * recipe_servings_changes, one batch per run, revertible with --revert=<batch>.
 * Only the recipe row changes (its own updated_at included); no events, no ingredient rows.
 * Kind proposals by unit (batch, yield): recipes:audit-servings --proposals=<file>; the unit
 * backfill: recipes:audit-servings --unit-proposals=<file>.
 */
class ApplyServings extends Command
{
    protected $signature = 'recipes:apply-servings
        {file? : Reviewed proposals file (JSON)}
        {--dry-run : Check and list the changes without saving}
        {--revert= : Revert the changes of this batch id instead}';

    protected $description = 'Apply (or revert) reviewed servings proposals with a before-value check and a change log';

    private const FIELDS = ['servings', 'servings_kind', 'serving_type', 'serving_unit', 'portions_per_batch'];

    /**
     * Proposal keys per field: [before, after].
     */
    private const KEYS = [
        'servings' => ['servings_before', 'servings_after'],
        'servings_kind' => ['kind_before', 'kind_after'],
        'serving_type' => ['type_before', 'type_after'],
        'serving_unit' => ['unit_before', 'unit_after'],
        'portions_per_batch' => ['portions_per_batch_before', 'portions_per_batch_after'],
    ];

    /**
     * @var list<array{id: int|string, url: string, change: string, reason: string, status: string}>
     */
    private array $rows = [];

    public function handle(): int
    {
        // The console application reuses command instances (tests, Artisan::call).
        $this->rows = [];
        $revert = $this->option('revert');

        if (is_string($revert) && $revert !== '') {
            return $this->revert($revert);
        }

        $file = $this->argument('file');

        if (! is_string($file) || ! is_file($file)) {
            $this->error('Give a readable proposals file (or --revert=<batch>).');

            return self::FAILURE;
        }

        try {
            $proposals = json_decode((string) file_get_contents($file), true, flags: JSON_THROW_ON_ERROR);
        } catch (\JsonException $e) {
            $this->error('Invalid JSON: '.$e->getMessage());

            return self::FAILURE;
        }

        if (! is_array($proposals) || ! array_is_list($proposals)) {
            $this->error('The file must contain a JSON array of proposals.');

            return self::FAILURE;
        }

        $dryRun = (bool) $this->option('dry-run');
        $batch = (string) Str::uuid();
        $source = basename($file);
        $seen = [];

        foreach ($proposals as $index => $proposal) {
            $this->propose($proposal, $index, $dryRun, $batch, $source, $seen);
        }

        $this->report($dryRun ? 'would apply' : 'applied');

        if (! $dryRun && collect($this->rows)->contains('status', 'applied')) {
            $this->info("Batch {$batch}. Revert with: php artisan recipes:apply-servings --revert={$batch}");
        }

        return self::SUCCESS;
    }

    /**
     * @param  array<int, true>  $seen
     */
    private function propose(mixed $proposal, int $index, bool $dryRun, string $batch, string $source, array &$seen): void
    {
        if (! is_array($proposal) || ! is_int($proposal['id'] ?? null) || ! array_key_exists('servings_before', $proposal) || ! array_key_exists('servings_after', $proposal)) {
            $this->row('#'.$index, null, '', '', 'invalid: needs integer id, servings_before and servings_after');

            return;
        }

        $id = $proposal['id'];
        $reason = is_string($proposal['reason'] ?? null) ? $proposal['reason'] : '';

        if (isset($seen[$id])) {
            $this->row($id, null, '', $reason, 'skipped: duplicate id');

            return;
        }

        $seen[$id] = true;

        $recipe = Recipe::withTrashed()->find($id);

        if ($recipe === null || $recipe->trashed()) {
            $this->row($id, null, '', $reason, $recipe === null ? 'skipped: not found' : 'skipped: trashed');

            return;
        }

        $before = self::snapshot($recipe);
        $after = $this->after($proposal, $before);

        if (is_string($after)) {
            $this->row($id, $recipe, '', $reason, 'invalid: '.$after);

            return;
        }

        $change = self::describe($before, $after);

        if ($mismatch = self::mismatch($proposal, $before)) {
            $this->row($id, $recipe, $change, $reason, 'skipped: changed since proposal ('.$mismatch.')');

            return;
        }

        if (self::same($before, $after)) {
            $this->row($id, $recipe, $change, $reason, 'unchanged');

            return;
        }

        if ($dryRun) {
            $this->row($id, $recipe, $change, $reason, 'would apply');

            return;
        }

        $applied = DB::transaction(function () use ($id, $proposal, $after, $reason, $batch, $source): bool {
            /** @var Recipe|null $recipe */
            $recipe = Recipe::query()->lockForUpdate()->find($id);

            // Checked again under the row lock.
            if ($recipe === null || self::mismatch($proposal, $before = self::snapshot($recipe)) !== null) {
                return false;
            }

            self::write($recipe, $after);

            RecipeServingsChange::query()->create([
                'recipe_id' => $recipe->id,
                'batch' => $batch,
                'before' => $before,
                'after' => $after,
                'reason' => $reason !== '' ? Str::limit($reason, 250) : null,
                'source' => Str::limit($source, 250),
                'applied_at' => now(),
            ]);

            return true;
        });

        $this->row($id, $recipe, $change, $reason, $applied ? 'applied' : 'skipped: changed while applying');
    }

    private function revert(string $batch): int
    {
        $dryRun = (bool) $this->option('dry-run');

        $changes = RecipeServingsChange::query()
            ->where('batch', $batch)
            ->whereNull('reverted_at')
            ->orderByDesc('id')
            ->get();

        if ($changes->isEmpty()) {
            $this->warn("No changes to revert in batch {$batch}.");

            return self::SUCCESS;
        }

        foreach ($changes as $change) {
            $recipe = Recipe::withTrashed()->find($change->recipe_id);
            $description = self::describe($change->after, $change->before);

            if ($recipe === null || $recipe->trashed()) {
                $this->row($change->recipe_id, null, $description, (string) $change->reason, $recipe === null ? 'skipped: not found' : 'skipped: trashed');

                continue;
            }

            if (! self::same(self::snapshot($recipe), $change->after)) {
                $this->row($recipe->id, $recipe, $description, (string) $change->reason, 'skipped: changed since apply');

                continue;
            }

            if (! $dryRun) {
                DB::transaction(function () use ($recipe, $change): void {
                    self::write($recipe, $change->before);
                    $change->forceFill(['reverted_at' => now()])->save();
                });
            }

            $this->row($recipe->id, $recipe, $description, (string) $change->reason, $dryRun ? 'would revert' : 'reverted');
        }

        $this->report($dryRun ? 'would revert' : 'reverted');

        return self::SUCCESS;
    }

    /**
     * @return array{servings: int|float|null, servings_kind: string, serving_type: ?string, serving_unit: ?string, portions_per_batch: int|float|null}
     */
    private static function snapshot(Recipe $recipe): array
    {
        return [
            'servings' => self::number($recipe->servings),
            'servings_kind' => ($recipe->servings_kind ?? ServingsKind::Portions)->value,
            'serving_type' => $recipe->serving_type,
            'serving_unit' => $recipe->serving_unit?->value,
            'portions_per_batch' => self::number($recipe->portions_per_batch),
        ];
    }

    /**
     * The values after the proposal, or an error text.
     *
     * @param  array<mixed>  $proposal
     * @param  array{servings: int|float|null, servings_kind: string, serving_type: ?string, serving_unit: ?string, portions_per_batch: int|float|null}  $before
     * @return array{servings: int|float|null, servings_kind: string, serving_type: ?string, serving_unit: ?string, portions_per_batch: int|float|null}|string
     */
    private function after(array $proposal, array $before): array|string
    {
        $after = $before;

        foreach (['servings', 'portions_per_batch'] as $field) {
            $key = self::KEYS[$field][1];

            if (! array_key_exists($key, $proposal)) {
                continue;
            }

            $value = $proposal[$key];

            if ($value !== null && (! is_numeric($value) || (float) $value <= 0 || (float) $value > Servings::MAX_SERVINGS)) {
                return "{$key} must be null or a number above 0 up to ".Servings::MAX_SERVINGS;
            }

            $after[$field] = $value === null ? null : self::number(round((float) $value, 1));
        }

        if (array_key_exists('kind_after', $proposal)) {
            $kind = is_string($proposal['kind_after']) ? ServingsKind::tryFrom($proposal['kind_after']) : null;

            if ($kind === null) {
                return 'kind_after must be one of '.implode(', ', array_column(ServingsKind::cases(), 'value'));
            }

            $after['servings_kind'] = $kind->value;
        }

        if (array_key_exists('type_after', $proposal)) {
            $type = $proposal['type_after'];

            if ($type !== null && (! is_string($type) || mb_strlen(trim($type)) > RecipeJsonSchema::MAX_SERVING_TYPE)) {
                return 'type_after must be null or a text of up to '.RecipeJsonSchema::MAX_SERVING_TYPE.' characters';
            }

            $after['serving_type'] = $type === null || trim($type) === '' ? null : trim($type);
        }

        if (array_key_exists('unit_after', $proposal)) {
            $value = $proposal['unit_after'];
            $unit = is_string($value) ? ServingUnit::tryFrom($value) : null;

            if ($value !== null && $unit === null) {
                return 'unit_after must be null or one of '.implode(', ', ServingUnit::keys());
            }

            $after['serving_unit'] = $unit?->value;
        }

        // The kind follows the unit, as on every save; a different kind_after is refused, never overridden.
        if ($after['serving_unit'] !== null) {
            $kind = ServingUnit::from($after['serving_unit'])->kind()->value;

            if (array_key_exists('kind_after', $proposal) && $proposal['kind_after'] !== $kind) {
                return "kind_after must be {$kind} for unit {$after['serving_unit']} (the kind follows the unit)";
            }

            $after['servings_kind'] = $kind;
        }

        return $after;
    }

    /**
     * Why the recipe no longer matches the proposal's `before` values, null when it does.
     *
     * @param  array<mixed>  $proposal
     * @param  array{servings: int|float|null, servings_kind: string, serving_type: ?string, serving_unit: ?string, portions_per_batch: int|float|null}  $current
     */
    private static function mismatch(array $proposal, array $current): ?string
    {
        foreach (self::KEYS as $field => [$beforeKey]) {
            if (! array_key_exists($beforeKey, $proposal)) {
                continue;
            }

            $expected = $proposal[$beforeKey];

            if (! self::equal($field, $expected, $current[$field])) {
                return $field.' is '.self::show($current[$field]).', expected '.self::show($expected);
            }
        }

        return null;
    }

    /**
     * @param  array<string, mixed>  $a
     * @param  array<string, mixed>  $b
     */
    private static function same(array $a, array $b): bool
    {
        foreach (self::FIELDS as $field) {
            if (! self::equal($field, $a[$field] ?? null, $b[$field] ?? null)) {
                return false;
            }
        }

        return true;
    }

    private static function equal(string $field, mixed $a, mixed $b): bool
    {
        if ($a === null || $b === null) {
            return ($a === null || $a === '') && ($b === null || $b === '');
        }

        if (in_array($field, ['servings', 'portions_per_batch'], true)) {
            return is_numeric($a) && is_numeric($b) && abs((float) $a - (float) $b) < 0.05;
        }

        return trim((string) $a) === trim((string) $b);
    }

    /**
     * @param  array<string, mixed>  $values
     */
    private static function write(Recipe $recipe, array $values): void
    {
        $recipe->forceFill([
            'servings' => $values['servings'],
            'servings_kind' => $values['servings_kind'],
            'serving_type' => $values['serving_type'],
            // Older change rows have no unit.
            'serving_unit' => $values['serving_unit'] ?? null,
            'portions_per_batch' => $values['portions_per_batch'],
        ]);

        // Quietly: no model events (a reviewed change keeps a «Check servings» confirmation).
        $recipe->saveQuietly();
    }

    /**
     * «servings 1 -> 4, kind portions -> batch».
     *
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     */
    private static function describe(array $before, array $after): string
    {
        $parts = [];

        foreach (self::FIELDS as $field) {
            if (! self::equal($field, $before[$field] ?? null, $after[$field] ?? null)) {
                $label = ['servings' => 'servings', 'servings_kind' => 'kind', 'serving_type' => 'type', 'serving_unit' => 'unit', 'portions_per_batch' => 'per unit'][$field];
                $parts[] = $label.' '.self::show($before[$field] ?? null).' -> '.self::show($after[$field] ?? null);
            }
        }

        return $parts === [] ? '-' : implode(', ', $parts);
    }

    private static function show(mixed $value): string
    {
        return match (true) {
            $value === null => '–',
            is_float($value) || is_int($value) => (string) self::number((float) $value),
            is_scalar($value) => (string) $value,
            default => (string) json_encode($value),
        };
    }

    private static function number(?float $value): int|float|null
    {
        return $value === null ? null : (floor($value) === $value ? (int) $value : $value);
    }

    private function row(int|string $id, ?Recipe $recipe, string $change, string $reason, string $status): void
    {
        $this->rows[] = [
            'id' => $id,
            'url' => $recipe !== null ? route('recipes.show', $recipe) : '',
            'change' => $change,
            'reason' => Str::limit($reason, 60),
            'status' => $status,
        ];
    }

    private function report(string $done): void
    {
        if ($this->rows !== []) {
            $this->table(['ID', 'URL', 'Before -> after', 'Reason', 'Status'], array_map(array_values(...), $this->rows));
        }

        $counts = collect($this->rows)
            ->countBy(fn (array $row): string => str_starts_with($row['status'], 'skipped: changed') ? 'skipped: changed' : $row['status']);

        $this->info(sprintf(
            '%d proposal(s): %d %s, %s.',
            count($this->rows),
            $counts->get($done, 0),
            $done,
            $counts->except($done)->map(fn (int $count, string $status): string => "{$count} {$status}")->implode(', ') ?: 'nothing skipped',
        ));
    }
}
