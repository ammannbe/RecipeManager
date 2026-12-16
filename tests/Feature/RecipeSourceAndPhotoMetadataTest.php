<?php

namespace Tests\Feature;

use App\Enums\PhotoAiMark;
use App\Filament\Resources\Recipes\Pages\EditRecipe;
use App\Models\Recipe;
use App\Models\User;
use App\Services\Document;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Livewire\Livewire;
use Tests\TestCase;

class RecipeSourceAndPhotoMetadataTest extends TestCase
{
    public function test_a_recipe_source_can_be_stored_and_shown_on_the_public_page(): void
    {
        $recipe = Recipe::factory()->create(['is_public' => true, 'source' => 'Migusto']);

        $this->get(route('recipes.show', $recipe))
            ->assertOk()
            ->assertSee('Migusto');
    }

    public function test_a_recipe_without_a_source_shows_no_source_line(): void
    {
        $recipe = Recipe::factory()->create(['is_public' => true, 'source' => null]);

        $this->get(route('recipes.show', $recipe))
            ->assertOk()
            ->assertDontSee(__('Source').':');
    }

    public function test_photos_can_carry_a_source_and_ai_generated_flag(): void
    {
        $recipe = Recipe::factory()->create();
        Storage::disk('recipes')->put($recipe->getKey().'/photo.jpg', 'binary');

        $recipe->photos = [[
            'path' => 'photo.jpg',
            'source' => 'Unsplash',
            'is_ai_generated' => true,
        ]];
        $recipe->save();

        $document = $recipe->refresh()->photos->first();

        $this->assertSame('Unsplash', $document->source());
        $this->assertTrue($document->isAiGenerated());
    }

    public function test_legacy_plain_filename_photos_still_load(): void
    {
        $recipe = Recipe::factory()->create();
        Storage::disk('recipes')->put($recipe->getKey().'/legacy.jpg', 'binary');

        \DB::table('recipes')->where('id', $recipe->id)->update([
            'photos' => json_encode(['legacy.jpg']),
        ]);

        $document = $recipe->refresh()->photos->first();

        $this->assertSame('legacy.jpg', $document->name());
        $this->assertNull($document->source());
        $this->assertFalse($document->isAiGenerated());
    }

    public function test_editing_a_recipe_prefills_photo_metadata_for_the_form(): void
    {
        $admin = User::factory()->admin()->create();
        $recipe = Recipe::factory()->create(['author_id' => $admin->author_id]);
        Storage::disk('recipes')->put($recipe->getKey().'/photo.jpg', 'binary');
        $recipe->photos = [[
            'path' => 'photo.jpg',
            'source' => 'Own photo',
            'is_ai_generated' => false,
        ]];
        $recipe->save();

        $this->actingAs($admin);

        /** @var EditRecipe $instance */
        $instance = Livewire::test(EditRecipe::class, ['record' => $recipe->getKey()])->instance();

        /** @var array<string, mixed> $rawState */
        $rawState = $instance->form->getRawState();
        $state = $rawState['photos'];

        $this->assertSame('Own photo', array_values($state)[0]['source']);
        $this->assertSame('original', array_values($state)[0]['ai_mark']);
    }

    public function test_a_photo_has_exactly_one_ai_mark(): void
    {
        $recipe = Recipe::factory()->create();
        $recipe->photos = [
            ['path' => 'enhanced.jpg', 'source' => null, 'ai_mark' => 'enhanced'],
            // ai_mark wins over a contradicting legacy flag.
            ['path' => 'mixed.jpg', 'source' => null, 'ai_mark' => 'enhanced', 'is_ai_generated' => true],
            // Rows written before ai_mark existed.
            ['path' => 'old.jpg', 'source' => null, 'is_ai_generated' => true],
            ['path' => 'plain.jpg', 'source' => null, 'is_ai_generated' => false],
            ['path' => 'unknown.jpg', 'source' => null, 'ai_mark' => 'both'],
        ];
        $recipe->save();

        $marks = $recipe->refresh()->photos->map(fn (Document $photo): PhotoAiMark => $photo->aiMark())->all();

        $this->assertSame([PhotoAiMark::Enhanced, PhotoAiMark::Enhanced, PhotoAiMark::Generated, PhotoAiMark::Original, PhotoAiMark::Original], $marks);

        // Stored again with the derived flag only: never "enhanced" and "generated" together.
        $stored = json_decode((string) DB::table('recipes')->where('id', $recipe->id)->value('photos'), true);
        $this->assertSame(['ai_mark' => 'enhanced', 'is_ai_generated' => false], array_intersect_key($stored[1], ['ai_mark' => 1, 'is_ai_generated' => 1]));
        $this->assertSame(['ai_mark' => 'generated', 'is_ai_generated' => true], array_intersect_key($stored[2], ['ai_mark' => 1, 'is_ai_generated' => 1]));

        foreach ($recipe->photos as $photo) {
            $this->assertFalse($photo->isAiEnhanced() && $photo->isAiGenerated());
        }
    }

    public function test_the_recipe_page_shows_one_ai_label_per_photo(): void
    {
        app()->setLocale('de');
        $recipe = Recipe::factory()->create(['is_public' => true, 'photos' => [
            ['path' => 'enhanced.jpg', 'source' => 'Anna', 'ai_mark' => 'enhanced'],
        ]]);

        $this->withSession(['locale' => 'de'])->get(route('recipes.show', $recipe))
            ->assertOk()
            ->assertSee('KI optimiert · Anna')
            ->assertDontSee('KI generiert');

        $recipe->update(['photos' => [
            ['path' => 'a.jpg', 'source' => null, 'ai_mark' => 'generated'],
            ['path' => 'b.jpg', 'source' => null, 'ai_mark' => 'enhanced'],
            ['path' => 'c.jpg', 'source' => 'Anna', 'ai_mark' => 'original'],
        ]]);

        $this->withSession(['locale' => 'de'])->get(route('recipes.show', $recipe))
            ->assertOk()
            // Js::from() escapes the quotes.
            ->assertSee('ai_label\u0022:\u0022KI generiert\u0022', false)
            ->assertSee('ai_label\u0022:\u0022KI optimiert\u0022', false)
            ->assertSee('ai_label\u0022:null', false);
    }

    public function test_the_ai_mark_is_one_choice_in_the_form(): void
    {
        app()->setLocale('de');
        $admin = User::factory()->admin()->create();
        $recipe = Recipe::factory()->create(['author_id' => $admin->author_id, 'cookbook_id' => null]);
        Storage::disk('recipes')->put($recipe->getKey().'/photo.jpg', 'binary');
        $recipe->photos = [['path' => 'photo.jpg', 'source' => null, 'is_ai_generated' => true]];
        $recipe->save();

        $this->actingAs($admin);
        $component = Livewire::test(EditRecipe::class, ['record' => $recipe->getKey()]);
        $item = (string) array_key_first($component->get('data.photos'));

        // Buttons in this order, the legacy flag prefilled as "generated".
        $html = $component->html();
        $positions = array_map(fn (string $text): int|false => strpos($html, $text), ['value="original"', 'value="enhanced"', 'value="generated"', 'Original', 'KI optimiert', 'KI generiert']);
        $this->assertNotContains(false, $positions);
        $this->assertTrue($positions[0] < $positions[1] && $positions[1] < $positions[2]);
        $component->assertSet("data.photos.{$item}.ai_mark", 'generated');

        $component->set("data.photos.{$item}.ai_mark", 'enhanced')
            ->call('save')
            ->assertHasNoFormErrors();

        $photo = $recipe->fresh()->photos->sole();
        $this->assertSame(PhotoAiMark::Enhanced, $photo->aiMark());
        $this->assertFalse($photo->isAiGenerated());

        // Any other value is refused.
        $component->set("data.photos.{$item}.ai_mark", 'both')
            ->call('save')
            ->assertHasFormErrors(["photos.{$item}.ai_mark"]);
        $this->assertSame(PhotoAiMark::Enhanced, $recipe->fresh()->photos->sole()->aiMark());
    }
}
