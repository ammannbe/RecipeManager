<?php

namespace Tests\Feature;

use App\Enums\PhotoAiMark;
use App\Enums\ServingsKind;
use App\Enums\ServingUnit;
use App\Models\Category;
use App\Models\Cookbook;
use App\Models\Food;
use App\Models\IngredientAttribute;
use App\Models\Recipe;
use App\Models\Tag;
use App\Models\Unit;
use App\Models\User;
use App\Services\RecipeImport\RecipeImporter;
use App\Services\RecipeImport\RecipeJsonExporter;
use App\Services\RecipeImport\RecipeJsonSchema;
use App\Services\RecipeImport\RecipeJsonValidator;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class RecipeJsonExportTest extends TestCase
{
    /** A 1×1 PNG. */
    private const PNG = 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNkYPhfDwAChwGA60e6kgAAAABJRU5ErkJggg==';

    private function seedLookups(): void
    {
        Category::factory()->create(['name' => 'Dessert']);
        Unit::factory()->create(['name' => 'g', 'name_shortcut' => 'g']);
        Unit::factory()->create(['name' => 'Prise', 'name_shortcut' => null]);

        foreach (['Mehl', 'Butter', 'Margarine', 'Apfel', 'Salz'] as $food) {
            Food::factory()->create(['name' => $food]);
        }

        foreach (['gesiebt', 'weich', 'säuerlich', 'geschält'] as $attribute) {
            IngredientAttribute::factory()->create(['name' => $attribute]);
        }

        foreach (['Kuchen', 'Herbst'] as $tag) {
            Tag::factory()->create(['name' => $tag]);
        }
    }

    public function test_an_exported_recipe_can_be_imported_again(): void
    {
        $this->seedLookups();

        $user = User::factory()->admin()->create();
        Cookbook::factory()->create(['name' => 'Omas Backbuch', 'author_id' => $user->author_id]);

        $json = (string) json_encode(RecipeJsonSchema::example());
        $original = app(RecipeImporter::class)->import(
            app(RecipeJsonValidator::class)->validate($json),
            $user
        );

        $exported = app(RecipeJsonExporter::class)->toJson($original);

        $decoded = json_decode($exported, true);
        $decoded['name'] = 'Apfelkuchen 2';

        $copy = app(RecipeImporter::class)->import(
            app(RecipeJsonValidator::class)->validate((string) json_encode($decoded)),
            $user
        );

        $this->assertSame('Apfelkuchen 2', $copy->name);
        $this->assertSame($original->category_id, $copy->category_id);
        $this->assertSame($original->cookbook_id, $copy->cookbook_id);
        $this->assertSame($original->servings, $copy->servings);
        $this->assertEqualsCanonicalizing(
            $original->tags->pluck('name')->all(),
            $copy->tags->pluck('name')->all()
        );
        $this->assertSame(
            $original->ingredients()->count(),
            $copy->ingredients()->count()
        );
        $this->assertSame(
            $original->ingredientGroups()->pluck('name')->all(),
            $copy->ingredientGroups()->pluck('name')->all()
        );
    }

    public function test_the_serving_unit_round_trips_and_sets_the_kind(): void
    {
        $this->seedLookups();
        $user = User::factory()->admin()->create();
        Cookbook::factory()->create(['name' => 'Omas Backbuch', 'author_id' => $user->author_id]);
        $import = fn (array $data): Recipe => app(RecipeImporter::class)->import(
            app(RecipeJsonValidator::class)->validate((string) json_encode($data)),
            $user
        );

        // The example's "piece" is a yield; the export writes the key and the label (older importers).
        $cake = $import(RecipeJsonSchema::example());
        $this->assertSame(ServingUnit::Piece, $cake->serving_unit);
        $this->assertSame(ServingsKind::Yield, $cake->servings_kind);

        $exported = app(RecipeJsonExporter::class)->toArray($cake);
        $this->assertSame('piece', $exported['serving_unit']);
        $this->assertSame('Stück', $exported['serving_type']);
        $this->assertSame('yield', $exported['servings_kind']);
        $this->assertNull($exported['portions_per_batch']);

        $copy = $import([...$exported, 'name' => 'Apfelkuchen 2']);
        $this->assertSame(ServingUnit::Piece, $copy->serving_unit);

        // Older JSON: an exact label as serving_type text still works, with a matching kind.
        $tray = $import([...RecipeJsonSchema::example(), 'serving_unit' => null, 'name' => 'Blechkuchen', 'servings' => 1, 'serving_type' => 'Blech', 'servings_kind' => 'batch', 'portions_per_batch' => 12]);
        $this->assertSame(ServingUnit::Tray, $tray->serving_unit);
        $this->assertSame(ServingsKind::Batch, $tray->servings_kind);
        $this->assertSame(12.0, $tray->portions_per_batch);
        $this->assertSame(12, app(RecipeJsonExporter::class)->toArray($tray)['portions_per_batch']);

        // Portions per unit only for batches.
        $jam = $import([...RecipeJsonSchema::example(), 'serving_unit' => null, 'name' => 'Konfitüre', 'serving_type' => 'Gläser', 'portions_per_batch' => 12]);
        $this->assertSame(ServingUnit::Jar, $jam->serving_unit);
        $this->assertSame(ServingsKind::Yield, $jam->servings_kind);
        $this->assertNull($jam->portions_per_batch);

        // Without any unit: portions.
        $soup = $import([...RecipeJsonSchema::example(), 'serving_unit' => null, 'name' => 'Suppe']);
        $this->assertSame(ServingUnit::Portion, $soup->serving_unit);

        $errors = function (array $data): array {
            try {
                app(RecipeJsonValidator::class)->validate((string) json_encode($data));
            } catch (ValidationException $e) {
                return $e->errors()['json'];
            }

            return [];
        };

        // Unknown text, unknown keys and a kind against the unit are refused, never dropped silently.
        $this->assertStringContainsString('«Säckli à 20 Stk.»', implode(' ', $errors([...RecipeJsonSchema::example(), 'serving_unit' => null, 'serving_type' => 'Säckli à 20 Stk.'])));
        $this->assertStringContainsString('"jar"', implode(' ', $errors([...RecipeJsonSchema::example(), 'serving_unit' => null, 'serving_type' => 'Gläser à 220 g'])));
        $this->assertNotSame([], $errors([...RecipeJsonSchema::example(), 'serving_unit' => 'Stück']));
        $this->assertNotSame([], $errors([...RecipeJsonSchema::example(), 'servings_kind' => 'portions']));
        $this->assertNotSame([], $errors([...RecipeJsonSchema::example(), 'servings_kind' => 'pieces']));
        $this->assertNotSame([], $errors([...RecipeJsonSchema::example(), 'serving_unit' => null, 'servings_kind' => 'batch']));
    }

    public function test_the_export_omits_photos_by_default(): void
    {
        $this->seedLookups();

        $user = User::factory()->admin()->create();
        Cookbook::factory()->create(['name' => 'Omas Backbuch', 'author_id' => $user->author_id]);

        $recipe = app(RecipeImporter::class)->import(
            app(RecipeJsonValidator::class)->validate((string) json_encode(RecipeJsonSchema::example())),
            $user
        );

        $data = app(RecipeJsonExporter::class)->toArray($recipe);

        $this->assertSame([], $data['photos']);
        $this->assertSame('apfelkuchen.json', app(RecipeJsonExporter::class)->filename($recipe));
    }

    public function test_exported_photos_keep_their_source_and_ai_mark(): void
    {
        Storage::fake('recipes');
        $recipe = Recipe::factory()->create(['photos' => [
            ['path' => 'a.png', 'source' => 'Anna', 'ai_mark' => 'enhanced'],
        ]]);
        Storage::disk('recipes')->put($recipe->id.'/a.png', (string) base64_decode(self::PNG));

        $data = app(RecipeJsonExporter::class)->toArray($recipe, withPhotos: true);
        $photo = $data['photos'][0];

        $this->assertSame(['filename' => 'a.png', 'source' => 'Anna', 'ai_mark' => 'enhanced', 'is_ai_generated' => false], array_diff_key($photo, ['data' => 1]));
        $this->assertStringStartsWith('data:image/png;base64,', $photo['data']);

        // The import reads it back with the same mark.
        $parsed = app(RecipeJsonValidator::class)->validate((string) json_encode([...RecipeJsonSchema::example(), 'photos' => [$photo]]));
        $this->assertSame(PhotoAiMark::Enhanced, $parsed->photos[0]['ai_mark']);
    }

    public function test_the_import_accepts_only_one_ai_mark_per_photo(): void
    {
        $photo = ['filename' => 'a.png', 'data' => 'data:image/png;base64,'.self::PNG];
        $parse = fn (array $extra) => app(RecipeJsonValidator::class)->validate((string) json_encode([...RecipeJsonSchema::example(), 'photos' => [[...$photo, ...$extra]]]));

        $this->assertSame(PhotoAiMark::Generated, $parse(['is_ai_generated' => true])->photos[0]['ai_mark']);
        $this->assertSame(PhotoAiMark::Generated, $parse(['ai_mark' => 'generated', 'is_ai_generated' => true])->photos[0]['ai_mark']);
        $this->assertSame(PhotoAiMark::Original, $parse([])->photos[0]['ai_mark']);

        foreach ([['ai_mark' => 'enhanced', 'is_ai_generated' => true], ['ai_mark' => 'original', 'is_ai_generated' => true], ['ai_mark' => 'both']] as $extra) {
            try {
                $parse($extra);
                $this->fail('Accepted '.json_encode($extra));
            } catch (ValidationException) {
                $this->addToAssertionCount(1);
            }
        }
    }
}
