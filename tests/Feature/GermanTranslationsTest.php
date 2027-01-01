<?php

namespace Tests\Feature;

use App\Filament\Resources\Recipes\Pages\CreateRecipe;
use App\Filament\Resources\Recipes\Pages\EditRecipe;
use App\Models\Recipe;
use App\Models\User;
use Filament\Forms\Components\TextInput;
use Filament\Infolists\Components\TextEntry;
use Filament\Tables\Columns\TextColumn;
use Livewire\Livewire;
use RecursiveDirectoryIterator;
use RecursiveIteratorIterator;
use Tests\TestCase;

class GermanTranslationsTest extends TestCase
{
    /**
     * Words that are the same in both languages.
     *
     * @var list<string>
     */
    private const SAME_IN_GERMAN = ['Backend', 'Frontend', 'Name', 'Name A-Z', 'Name Z-A', 'Normal', 'Original', 'Cups (US)', 'Client', 'Administration', 'Offline', 'Total'];

    /**
     * @return array<string, string>
     */
    private function german(): array
    {
        /** @var array<string, string> $translations */
        $translations = json_decode((string) file_get_contents(lang_path('de.json')), true);

        return $translations;
    }

    /**
     * @param  array<string, mixed>  $lines
     * @return array<string, string>
     */
    private function dot(array $lines, string $prefix = ''): array
    {
        $flat = [];

        foreach ($lines as $key => $value) {
            is_array($value)
                ? $flat += $this->dot($value, $prefix.$key.'.')
                : $flat[$prefix.$key] = (string) $value;
        }

        return $flat;
    }

    public function test_labels_derived_from_a_name_are_translated(): void
    {
        app()->setLocale('de');

        $this->assertSame('Erstellt am', TextEntry::make('created_at')->getLabel());
        $this->assertSame('Aktualisiert am', TextColumn::make('updated_at')->getLabel());
        $this->assertSame('Name (Mehrzahl)', TextInput::make('name_plural')->getLabel());
        $this->assertSame('E-Mail', TextInput::make('email')->getLabel());

        app()->setLocale('en');

        $this->assertSame('Created at', TextEntry::make('created_at')->getLabel());
    }

    public function test_every_german_text_has_a_translation_with_the_same_placeholders(): void
    {
        foreach ($this->german() as $english => $german) {
            if (! in_array($english, self::SAME_IN_GERMAN, true)) {
                $this->assertNotSame($english, $german, "Not translated: {$english}");
            }

            preg_match_all('/:[A-Za-z_]+/', $english, $expected);
            preg_match_all('/:[A-Za-z_]+/', $german, $actual);

            $this->assertEqualsCanonicalizing($expected[0], $actual[0], "Placeholders differ: {$english}");
        }
    }

    public function test_german_texts_use_swiss_quotes_and_the_agreed_terms(): void
    {
        foreach ($this->german() as $english => $german) {
            $this->assertStringNotContainsString('"', $german, "Use «…» instead of \"…\": {$english}");
            $this->assertDoesNotMatchRegularExpression('/\b(User|Users|Usern)\b/', $german, "Use \"Benutzer\": {$english}");
            $this->assertDoesNotMatchRegularExpression('/Foto/', $german, "Use \"Bild\": {$english}");
        }
    }

    public function test_the_filament_overrides_address_the_reader_informally_and_still_match_filament(): void
    {
        $packages = [
            'filament-panels' => 'filament', 'filament-forms' => 'forms', 'filament-tables' => 'tables',
            'filament-actions' => 'actions', 'filament-notifications' => 'notifications', 'filament' => 'support',
        ];
        $checked = 0;

        foreach ($packages as $namespace => $package) {
            $directory = lang_path("vendor/{$namespace}/de");
            $files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($directory, RecursiveDirectoryIterator::SKIP_DOTS));

            foreach ($files as $file) {
                $relative = substr((string) $file->getPathname(), strlen($directory) + 1);
                $original = base_path("vendor/filament/{$package}/resources/lang/en/{$relative}");

                $this->assertFileExists($original, "Filament no longer has {$namespace}::{$relative}");

                /** @var array<string, mixed> $overrides */
                $overrides = require $file->getPathname();
                /** @var array<string, mixed> $english */
                $english = require $original;

                foreach ($this->dot($overrides) as $key => $text) {
                    $this->assertArrayHasKey($key, $this->dot($english), "{$namespace}::{$relative} no longer has {$key}");
                    $this->assertDoesNotMatchRegularExpression('/\b(Sie|Ihr|Ihre|Ihren|Ihrem|Ihnen|Ihrer)\b/', $text, "{$namespace}::{$relative} {$key}");
                    $checked++;
                }
            }
        }

        $this->assertGreaterThan(20, $checked);
    }

    public function test_the_overrides_are_in_use(): void
    {
        app()->setLocale('de');

        $this->assertSame('Bist du sicher, dass du das tun möchtest?', __('filament-actions::modal.confirmation'));
        $this->assertSame('(erforderlich)', __('filament::components/required-mark.label'));
        $this->assertSame('Melde dich an.', __('filament-panels::auth/pages/login.heading'));
        $this->assertSame('Bitte wählen', __('filament-forms::components.select.placeholder'));
    }

    public function test_error_pages_are_translated(): void
    {
        $this->get('/this-page-does-not-exist', ['Accept-Language' => 'de-CH,de;q=0.9'])
            ->assertNotFound()
            ->assertSee('Nicht gefunden');

        $this->get('/this-page-does-not-exist', ['Accept-Language' => 'en'])
            ->assertNotFound()
            ->assertSee('Not Found');
    }

    public function test_the_add_buttons_name_the_single_item(): void
    {
        app()->setLocale('de');
        $admin = User::factory()->create(['admin' => true]);
        $this->actingAs($admin);

        Livewire::test(CreateRecipe::class)
            ->assertSee('Zutat hinzufügen')
            ->assertSee('Zutatengruppe hinzufügen')
            ->assertDontSee('Zu «');

        $recipe = Recipe::factory()->create(['author_id' => $admin->author_id]);

        Livewire::test(EditRecipe::class, ['record' => $recipe->getRouteKey()])
            ->assertSee('Bild hinzufügen');

        app()->setLocale('en');

        Livewire::test(CreateRecipe::class)
            ->assertSee('Add ingredient group');
    }
}
