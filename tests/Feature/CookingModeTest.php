<?php

namespace Tests\Feature;

use App\Enums\ServingUnit;
use App\Models\Cookbook;
use App\Models\Recipe;
use App\Models\User;
use App\Services\CookingSteps;
use Tests\TestCase;

class CookingModeTest extends TestCase
{
    /**
     * @param  array<string, mixed>  $attributes
     */
    private function recipe(array $attributes = []): Recipe
    {
        return Recipe::factory()->create([
            'is_public' => true,
            'cookbook_id' => null,
            'instructions' => '<ol><li><p>Ofen vorheizen.</p></li><li><p>45 Min. backen.</p></li></ol>',
            ...$attributes,
        ]);
    }

    public function test_list_items_paragraphs_and_headings_become_steps(): void
    {
        $steps = CookingSteps::fromHtml('<h2>Teig</h2><ol><li><p>Mehl <b>sieben</b>.</p></li><li><p>Kneten</p><ul><li>sanft</li></ul></li></ol><h3>Füllung</h3><p>Äpfel schälen.</p><p></p>Loser Text<br>zweite Zeile');

        $this->assertSame(['Mehl sieben.', 'Kneten sanft', 'Äpfel schälen.', 'Loser Text zweite Zeile'], array_column($steps, 'text'));
        $this->assertSame(['Teig', 'Teig', 'Füllung', 'Füllung'], array_column($steps, 'section'));
        $this->assertSame('Mehl <strong>sieben</strong>.', $steps[0]['html']);
        $this->assertSame('Kneten<br>sanft', $steps[1]['html']);

        // Plain paragraphs (no list) and odd nesting.
        $this->assertSame(['A', 'B Link'], array_column(CookingSteps::fromHtml('<div><p>A</p><div>B <a href="javascript:alert(1)">Link</a></div></div>'), 'text'));
        $this->assertSame(['Nur Text'], array_column(CookingSteps::fromHtml('Nur Text'), 'text'));
        $this->assertSame([], CookingSteps::fromHtml(''));
        $this->assertSame([], CookingSteps::fromHtml('<p> </p><ol><li></li></ol>'));
        $this->assertCount(2, CookingSteps::fromHtml('<ol><li>Eins<li>Zwei</ol>'));
    }

    public function test_steps_are_sanitized(): void
    {
        $steps = CookingSteps::fromHtml('<ol><li onclick="x()">Rühren<script>alert(1)</script><img src=x onerror=alert(1)><iframe src="//evil"></iframe> &lt;b&gt;fett&lt;/b&gt; <span style="color:red" class="x">rot</span></li></ol>');

        $this->assertCount(1, $steps);
        $this->assertSame('Rühren &lt;b&gt;fett&lt;/b&gt; rot', $steps[0]['html']);
        $this->assertStringNotContainsString('alert', $steps[0]['html']);
        $this->assertStringNotContainsString('onclick', $steps[0]['html']);
    }

    public function test_durations_become_timers(): void
    {
        $cases = [
            '45 Min. backen' => [['45 Min.', 2700]],
            '1 Std. 30 Min. ruhen' => [['1 Std. 30 Min.', 5400]],
            '10–12 Minuten köcheln' => [['10–12 Minuten', 600]],
            '10 bis 12 Minuten' => [['10 bis 12 Minuten', 600]],
            'eine halbe Stunde kühlen' => [['eine halbe Stunde', 1800]],
            'eine Viertelstunde' => [['eine Viertelstunde', 900]],
            '1½ Stunden' => [['1½ Stunden', 5400]],
            '1,5 h' => [['1,5 h', 5400]],
            'eine Minute rühren, dann 2 h' => [['eine Minute', 60], ['2 h', 7200]],
            '30 Sekunden mixen' => [['30 Sekunden', 30]],
            'bei 200 Grad, 2 Personen, 3 Eier' => [],
            'über Nacht ruhen' => [],
            'Stundenlohn, Minutensteak' => [],
            '5 Tage' => [],
        ];

        foreach ($cases as $text => $expected) {
            $this->assertSame($expected, array_map(fn (array $duration): array => [$duration['label'], $duration['seconds']], CookingSteps::durations($text)), $text);
        }

        $step = CookingSteps::fromHtml('<p>Teig 1 Std. ruhen &amp; 10–12 Minuten backen.</p>')[0];
        $this->assertSame([['label' => '1 Std.', 'seconds' => 3600], ['label' => '10–12 Minuten', 'seconds' => 600]], $step['timers']);
        $this->assertSame('Teig <button type="button" class="cook-timer" data-timer-seconds="3600" data-timer-label="1 Std.">1 Std.</button> ruhen &amp; <button type="button" class="cook-timer" data-timer-seconds="600" data-timer-label="10–12 Minuten">10–12 Minuten</button> backen.', $step['html']);
    }

    public function test_guests_see_the_cooking_mode_of_published_recipes_only(): void
    {
        $public = $this->recipe(['name' => 'Zopf']);
        $owner = User::factory()->create();
        $private = $this->recipe(['is_public' => false, 'author_id' => $owner->author_id]);
        $inPublicCookbook = $this->recipe(['is_public' => false, 'cookbook_id' => Cookbook::factory()->create(['is_public' => true])->id]);

        $this->withHeader('Accept-Language', 'de-CH')->get(route('recipes.cook', $public))
            ->assertOk()
            ->assertSee('Kochmodus')
            ->assertSee('Schritt 1 von 2')
            ->assertSee('data-timer-seconds="2700"', false)
            ->assertSee('<meta name="robots" content="noindex">', false)
            ->assertSee('<link rel="canonical" href="'.route('recipes.show', $public).'">', false);

        $this->get(route('recipes.cook', $inPublicCookbook))->assertOk();
        $this->get(route('recipes.cook', $private))->assertNotFound();

        $this->actingAs(User::factory()->create());
        $this->get(route('recipes.cook', $private))->assertNotFound();

        $this->actingAs($owner)->get(route('recipes.cook', $private))->assertOk();
    }

    public function test_the_page_has_the_checklist_servings_times_and_a_link_from_the_recipe(): void
    {
        $recipe = $this->recipe(['servings' => 2, 'serving_unit' => ServingUnit::Jar, 'prep_minutes' => 10, 'cook_minutes' => 45]);

        $this->withHeader('Accept-Language', 'de-CH')->get(route('recipes.cook', ['recipe' => $recipe, 'servings' => 4]))
            ->assertOk()
            ->assertSee('start: 4', false)
            ->assertSee('fixedYield: true', false)
            ->assertSee('Vorbereiten')
            ->assertSee('Total')
            ->assertSee('data-cooking-ingredients', false)
            ->assertSee('Bildschirm bleibt an');

        // Invalid start values fall back to the recipe's servings.
        $this->get(route('recipes.cook', ['recipe' => $recipe, 'servings' => 'abc']))->assertOk()->assertSee('start: null', false);
        $this->get(route('recipes.cook', ['recipe' => $recipe, 'servings' => 5000]))->assertOk()->assertSee('start: null', false);

        $this->get(route('recipes.show', $recipe))
            ->assertOk()
            ->assertSee('href="'.route('recipes.cook', $recipe).'"', false)
            ->assertSee('data-cooking-mode-link', false);
    }

    public function test_a_recipe_without_steps_still_opens(): void
    {
        $recipe = $this->recipe(['instructions' => '<p> </p>']);

        $this->withHeader('Accept-Language', 'de-CH')->get(route('recipes.cook', $recipe))
            ->assertOk()
            ->assertSee('Dieses Rezept hat noch keine Zubereitungsschritte.');
    }
}
