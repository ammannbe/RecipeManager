<?php

namespace App\Console\Commands;

use App\Models\Recipe;
use App\Services\Servings;
use Illuminate\Console\Command;
use Illuminate\Support\Collection;

/**
 * @phpstan-type Row array{id: int, name: string, url: string, servings: int|float|null, serving_type: ?string, servings_kind: string, portions_per_batch: int|float|null, reasons: list<string>}
 *
 * Lists recipes whose servings look suspicious, with reason codes (Servings::REASONS).
 * Read-only: it never changes recipes. Reviewed proposals go through recipes:apply-servings;
 * --proposals writes them for the kind a serving type implies (batch or yield, by unit).
 */
class AuditServings extends Command
{
    protected $signature = 'recipes:audit-servings
        {--reason=* : Only these reason codes}
        {--format=table : table, csv or json}
        {--output= : Write the CSV/JSON to this file instead of the console}
        {--proposals= : Also write recipes:apply-servings proposals (kind by unit) to this file}';

    protected $description = 'List recipes with suspicious servings (reason codes, CSV/JSON export)';

    public function handle(): int
    {
        $format = (string) $this->option('format');

        if (! in_array($format, ['table', 'csv', 'json'], true)) {
            $this->error('--format must be table, csv or json.');

            return self::FAILURE;
        }

        /** @var list<string> $only */
        $only = array_values(array_filter((array) $this->option('reason'), 'is_string'));
        $unknown = array_diff($only, array_keys(Servings::REASONS));

        if ($unknown !== []) {
            $this->error('Unknown reason code(s): '.implode(', ', $unknown).'. Known: '.implode(', ', array_keys(Servings::REASONS)));

            return self::FAILURE;
        }

        $rows = $this->rows($only);

        if ($format === 'table') {
            if ($rows->isNotEmpty()) {
                $this->table(
                    ['ID', 'Name', 'Servings', 'Type', 'Kind', 'Per unit', 'Reasons'],
                    $rows->map(fn (array $row): array => [
                        $row['id'], $row['name'], $row['servings'] ?? '-', $row['serving_type'] ?? '-',
                        $row['servings_kind'], $row['portions_per_batch'] ?? '-', implode(', ', $row['reasons']),
                    ])->all(),
                );
            }
        } else {
            $content = $format === 'json' ? $this->json($rows) : $this->csv($rows);
            $output = $this->option('output');

            if (is_string($output) && $output !== '') {
                file_put_contents($output, $content);
                $this->info("Written to {$output}.");
            } else {
                $this->output->write($content);
            }
        }

        if ($format === 'table' || $this->option('output')) {
            $this->summary($rows);
        }

        $proposals = $this->option('proposals');

        if (is_string($proposals) && $proposals !== '') {
            $this->proposals($rows, $proposals);
        }

        return self::SUCCESS;
    }

    /**
     * Kind proposals (Servings::kindProposal()) of the listed recipes with a KIND_REASONS reason,
     * in the recipes:apply-servings format with all before values. Review (delete the lines that
     * are portions after all, e.g. 4 Stück Cordon bleu), then apply with --dry-run first.
     *
     * @param  Collection<int, Row>  $rows
     */
    private function proposals(Collection $rows, string $file): void
    {
        $ids = $rows->filter(fn (array $row): bool => array_intersect($row['reasons'], Servings::KIND_REASONS) !== [])->pluck('id');

        $proposals = Recipe::query()->whereKey($ids->all())->orderBy('id')->get()
            ->map(fn (Recipe $recipe): ?array => Servings::kindProposal($recipe))
            ->filter()
            ->values();

        file_put_contents($file, json_encode($proposals->all(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n");

        $counts = $proposals->countBy('kind_after');
        $this->info(sprintf(
            '%d kind proposal(s) written to %s (%d yield, %d batch). Review them, then: php artisan recipes:apply-servings %s --dry-run',
            $proposals->count(), $file, $counts->get('yield', 0), $counts->get('batch', 0), $file,
        ));
    }

    /**
     * @param  list<string>  $only
     * @return Collection<int, Row>
     */
    private function rows(array $only): Collection
    {
        $rows = collect();

        Recipe::query()->orderBy('id')->chunkById(200, function (Collection $recipes) use ($only, $rows): void {
            foreach ($recipes as $recipe) {
                /** @var Recipe $recipe */
                $reasons = Servings::reasons($recipe);

                if ($only !== []) {
                    $reasons = array_values(array_intersect($reasons, $only));
                }

                if ($reasons === []) {
                    continue;
                }

                $rows->push([
                    'id' => $recipe->id,
                    'name' => $recipe->name,
                    'url' => route('recipes.show', $recipe),
                    'servings' => Servings::number($recipe->servings),
                    'serving_type' => $recipe->serving_type,
                    'servings_kind' => $recipe->servings_kind->value,
                    'portions_per_batch' => Servings::number($recipe->portions_per_batch),
                    'reasons' => $reasons,
                ]);
            }
        });

        return $rows;
    }

    /**
     * @param  Collection<int, Row>  $rows
     */
    private function json(Collection $rows): string
    {
        return json_encode($rows->values()->all(), JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR)."\n";
    }

    /**
     * @param  Collection<int, Row>  $rows
     */
    private function csv(Collection $rows): string
    {
        $handle = fopen('php://temp', 'r+');
        assert($handle !== false);

        fputcsv($handle, ['id', 'name', 'url', 'servings', 'serving_type', 'servings_kind', 'portions_per_batch', 'reasons'], escape: '');

        foreach ($rows as $row) {
            fputcsv($handle, [
                $row['id'], $row['name'], $row['url'], $row['servings'], $row['serving_type'],
                $row['servings_kind'], $row['portions_per_batch'], implode(' ', $row['reasons']),
            ], escape: '');
        }

        rewind($handle);
        $content = (string) stream_get_contents($handle);
        fclose($handle);

        return $content;
    }

    /**
     * @param  Collection<int, Row>  $rows
     */
    private function summary(Collection $rows): void
    {
        $this->info($rows->count().' recipe(s) with suspicious servings.');

        $counts = $rows->pluck('reasons')->flatten()->countBy()->sortDesc();

        if ($counts->isNotEmpty()) {
            $this->table(
                ['Reason', 'Recipes', 'Meaning'],
                $counts->map(fn (int $count, string $reason): array => [$reason, $count, Servings::REASONS[$reason]])->values()->all(),
            );
        }
    }
}
