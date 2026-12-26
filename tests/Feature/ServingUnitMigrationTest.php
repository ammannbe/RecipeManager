<?php

namespace Tests\Feature;

use App\Enums\ServingsKind;
use App\Enums\ServingUnit;
use App\Models\Recipe;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Testing\PendingCommand;
use Tests\TestCase;

/**
 * The serving unit migration assigns the unit of a legacy text that is a unit of the list 1:1
 * (same kind only); everything else is left for the reviewed backfill.
 */
class ServingUnitMigrationTest extends TestCase
{
    private const MIGRATION = '2026_12_24_090000_add_serving_unit_to_recipes_table.php';

    /**
     * Schema changes commit implicitly on MariaDB: no wrapping transaction, the rows are removed at the end.
     *
     * @return array<int, string|null>
     */
    protected function connectionsToTransact(): array
    {
        return [];
    }

    public function test_exact_texts_get_their_unit_and_everything_else_stays_for_the_backfill(): void
    {
        $recipes = [
            'cake' => $this->recipe(['servings' => 1, 'serving_type' => 'Kuchen', 'servings_kind' => ServingsKind::Batch]),
            'tray' => $this->recipe(['servings' => 1, 'serving_type' => ' blech ', 'servings_kind' => ServingsKind::Batch, 'portions_per_batch' => 12]),
            'loaf' => $this->recipe(['servings' => 2, 'serving_type' => 'Laib', 'servings_kind' => ServingsKind::Batch]),
            'portions' => $this->recipe(['servings' => 4, 'serving_type' => 'Personen']),
            'jar' => $this->recipe(['servings' => 6, 'serving_type' => 'Gläser', 'servings_kind' => ServingsKind::Yield]),
            // Kind would change (portions → yield): reviewed backfill only.
            'pieces' => $this->recipe(['servings' => 46, 'serving_type' => 'Stück']),
            // Not 1:1 (first word only, unknown, empty): untouched.
            'partial' => $this->recipe(['servings' => 6, 'serving_type' => 'Gläser à 220 g', 'servings_kind' => ServingsKind::Yield]),
            'unknown' => $this->recipe(['servings' => 8, 'serving_type' => 'Säckli']),
            'empty' => $this->recipe(['servings' => 4, 'serving_type' => null]),
            // Already chosen: kept.
            'chosen' => $this->recipe(['servings' => 3, 'serving_type' => 'Portionen', 'serving_unit' => ServingUnit::Portion]),
        ];
        $recipes['cake']->forceFill(['servings_checked_at' => now()->subDay()])->saveQuietly();
        $updatedAt = DB::table('recipes')->where('id', $recipes['cake']->id)->value('updated_at');
        $checkedAt = DB::table('recipes')->where('id', $recipes['cake']->id)->value('servings_checked_at');
        $ids = collect($recipes)->map->getKey()->values()->all();
        $file = sys_get_temp_dir().'/unit-proposals-'.uniqid().'.json';

        try {
            $this->migration('down');
            $this->assertFalse(Schema::hasColumn('recipes', 'serving_unit'));
            $this->assertSame('Kuchen', DB::table('recipes')->where('id', $recipes['cake']->id)->value('serving_type'));

            $this->migration('up');

            $unit = fn (string $key): ?string => DB::table('recipes')->where('id', $recipes[$key]->id)->value('serving_unit');
            $this->assertSame('cake', $unit('cake'));
            $this->assertSame('tray', $unit('tray'));
            $this->assertSame('bread', $unit('loaf'));
            $this->assertSame('portion', $unit('portions'));
            $this->assertSame('jar', $unit('jar'));
            $this->assertNull($unit('pieces'), 'the kind would change');
            $this->assertNull($unit('partial'));
            $this->assertNull($unit('unknown'));
            $this->assertNull($unit('empty'));
            // A chosen unit was gone with the column; the text maps to the same one again.
            $this->assertSame('portion', $unit('chosen'));

            // Lossless: the old text, the kind, the confirmation and updated_at stay.
            $cake = $recipes['cake']->fresh();
            $this->assertSame('Kuchen', $cake->serving_type);
            $this->assertSame(ServingsKind::Batch, $cake->servings_kind);
            $this->assertSame($updatedAt, DB::table('recipes')->where('id', $cake->id)->value('updated_at'));
            $this->assertSame($checkedAt, DB::table('recipes')->where('id', $cake->id)->value('servings_checked_at'));
            $this->assertSame(' blech ', $recipes['tray']->fresh()->serving_type);
            $this->assertSame(12.0, $recipes['tray']->fresh()->portions_per_batch);
            $this->assertSame(ServingsKind::Portions, $recipes['pieces']->fresh()->servings_kind);

            // The reviewed backfill only proposes what the migration left (the kind change included).
            $this->command('recipes:audit-servings', ['--unit-proposals' => $file])->assertSuccessful();
            /** @var list<array<string, mixed>> $proposals */
            $proposals = json_decode((string) file_get_contents($file), true);
            $proposed = array_column($proposals, 'id');
            $this->assertEqualsCanonicalizing([$recipes['pieces']->id, $recipes['partial']->id, $recipes['empty']->id], array_values(array_intersect($proposed, $ids)));

            // Down drops the unit only; the legacy texts are all still there.
            $this->migration('down');
            $this->assertFalse(Schema::hasColumn('recipes', 'serving_unit'));
            $this->assertSame(['Kuchen', ' blech ', 'Laib', 'Personen', 'Gläser', 'Stück'], DB::table('recipes')->whereIn('id', array_slice($ids, 0, 6))->orderBy('id')->pluck('serving_type')->all());
        } finally {
            if (! Schema::hasColumn('recipes', 'serving_unit')) {
                $this->migration('up');
            }

            DB::table('recipes')->whereIn('id', $ids)->delete();
            @unlink($file);
            @unlink(substr($file, 0, -5).'.unmapped.json');
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function recipe(array $attributes): Recipe
    {
        return Recipe::factory()->create(['cookbook_id' => null, 'is_public' => true, ...$attributes]);
    }

    /**
     * @param  array<string, mixed>  $parameters
     */
    private function command(string $command, array $parameters = []): PendingCommand
    {
        $pending = $this->artisan($command, $parameters);
        $this->assertInstanceOf(PendingCommand::class, $pending);

        return $pending;
    }

    /**
     * Runs only this migration down or up again (called directly: migrate:rollback --path only
     * reaches the last batch, which other migration tests may have moved on).
     */
    private function migration(string $direction): void
    {
        $migration = include database_path('migrations/'.self::MIGRATION);
        $this->assertInstanceOf(Migration::class, $migration);
        $migration->{$direction}();
    }
}
