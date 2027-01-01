<?php

namespace Tests\Feature;

use App\Filament\Resources\Recipes\Pages\CreateRecipe;
use App\Models\Author;
use App\Models\Category;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Validator;
use Livewire\Livewire;
use Tests\TestCase;

class ValidationMessagesTest extends TestCase
{
    /**
     * The message of the first "food" error after saving a recipe whose ingredient row has no food.
     */
    private function missingFoodMessage(string $locale): string
    {
        app()->setLocale($locale);
        $this->actingAs(User::factory()->create(['admin' => true]));

        $component = Livewire::test(CreateRecipe::class)
            ->fillForm([
                'author_id' => Author::factory()->create()->id,
                'category_id' => Category::factory()->create()->id,
                'name' => 'Holunderbeerenlikör',
                'complexity' => 'simple',
                'instructions' => 'Mischen.',
                'ingredientGroups' => [
                    'group' => ['name' => 'Likör', 'topLevelIngredients' => ['row' => ['amount' => 500, 'food_id' => null]]],
                ],
            ])
            ->call('create')
            ->assertHasFormErrors();

        foreach ($component->errors()->toArray() as $key => $messages) {
            if (str_ends_with($key, '.food_id')) {
                return $messages[0];
            }
        }

        $this->fail('No error for the food field.');
    }

    public function test_german_messages_are_translated_and_keep_the_noun_capitalised(): void
    {
        $this->assertSame('Das Feld Lebensmittel muss ausgefüllt werden.', $this->missingFoodMessage('de'));
    }

    public function test_english_messages_stay_as_they_were(): void
    {
        $this->assertSame('The food field is required.', $this->missingFoodMessage('en'));
    }

    public function test_plain_laravel_validation_uses_the_german_text(): void
    {
        app()->setLocale('de');

        $errors = Validator::make(['name' => '', 'tags' => 'x'], ['name' => 'required', 'tags' => 'array'])->errors();

        $this->assertSame('Das Feld name muss ausgefüllt werden.', $errors->first('name'));
        $this->assertSame('Das Feld tags muss eine Liste sein.', $errors->first('tags'));
    }

    public function test_a_plural_field_name_reads_correctly(): void
    {
        app()->setLocale('de');

        $errors = Validator::make(['x' => ''], ['x' => 'required'], [], ['x' => 'Zubereitungsschritte'])->errors();

        $this->assertSame('Das Feld Zubereitungsschritte muss ausgefüllt werden.', $errors->first('x'));
    }

    public function test_the_german_files_define_every_key_of_the_framework(): void
    {
        foreach (['validation', 'auth', 'passwords', 'pagination'] as $file) {
            $framework = require base_path("vendor/laravel/framework/src/Illuminate/Translation/lang/en/{$file}.php");
            $german = require lang_path("de/{$file}.php");

            // "custom" and "attributes" are empty hooks for the app, the framework only shows an example.
            $keys = fn (array $lines): array => array_keys(Arr::dot(Arr::except($lines, ['custom', 'attributes'])));

            $this->assertEqualsCanonicalizing($keys($framework), $keys($german), "lang/de/{$file}.php");
        }
    }

    public function test_the_german_files_use_swiss_spelling(): void
    {
        $files = glob(lang_path('de/*.php')) ?: [];

        $this->assertNotEmpty($files);

        foreach ($files as $file) {
            $this->assertStringNotContainsString('ß', (string) file_get_contents($file), basename($file));
        }
    }
}
