<?php

namespace App\Providers;

use App\Auth\OidcProvider;
use App\Models\OAuthClient;
use App\Models\User;
use Filament\Forms\Components\Field;
use Filament\Infolists\Components\Entry;
use Filament\Tables\Columns\Column;
use Filament\Tables\Filters\BaseFilter;
use Illuminate\Contracts\Support\Htmlable;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;
use Laravel\Mcp\Server\Registrar;
use Laravel\Passport\Passport;
use SocialiteProviders\Manager\SocialiteWasCalled;
use Symfony\Component\HttpFoundation\Response;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        //
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        require_once app_path('helpers.php');

        // App\Listeners are registered by event discovery; listing them here as well ran them twice.
        Event::listen(function (SocialiteWasCalled $event): void {
            $event->extendSocialite('oidc', OidcProvider::class);
        });

        // The rich text editor state is deeply nested (doc > list > item > paragraph > text); Livewire's default
        // of 10 levels rejects editing the instructions of a recipe ("exceeds the maximum nesting depth").
        config(['livewire.payload.max_nesting_depth' => 30]);

        // Filament names a field in its validation messages by the label with a lowercased first letter
        // ("the food field is required"). German labels are nouns and stay capitalised ("Das Feld Lebensmittel muss
        // ausgefüllt werden"), so German uses the label as it is; a validationAttribute() on a field still wins.
        Field::configureUsing(function (Field $field): void {
            $field->translateLabel();
            $field->validationAttribute(function (Field $component): ?string {
                if (! str_starts_with(app()->getLocale(), 'de')) {
                    return null;
                }

                $label = $component->getLabel();

                return $label instanceof Htmlable ? null : (string) $label;
            });
        });

        // Labels Filament derives from the name ("Created at") or that are given as a plain string pass through the
        // translator as well; a text without an entry in lang/*.json stays as it is.
        foreach ([Entry::class, Column::class, BaseFilter::class] as $component) {
            $component::configureUsing(fn ($instance) => $instance->translateLabel());
        }

        Blade::directive('nl2br', function (string $expression) {
            return "<?php echo nl2br(e($expression)); ?>";
        });

        // The "recipes" disk has no public URL; route Filament's FileUpload previews through the authorized photo route.
        Storage::disk('recipes')->buildTemporaryUrlsUsing(function (string $path) {
            [$recipe, $filename] = array_pad(explode('/', $path, 2), 2, null);

            if ($recipe === null || $filename === null) {
                return '';
            }

            return route('recipes.photo', ['recipe' => $recipe, 'filename' => $filename]);
        });

        $this->configurePassport();
    }

    /**
     * OAuth for companion apps like Shoppinglist (authorization code grant, see AGENTS.md).
     */
    private function configurePassport(): void
    {
        // Clients may ask for "recipes" or for no scope at all; both grant the same access.
        // mcp:use is the only scope of AI clients (laravel/mcp); their permissions live in mcp_grants.
        Passport::tokensCan([
            'recipes' => 'Read the recipes you can see and save new private recipes',
            Registrar::OAUTH_SCOPE => 'Use the recipes as an AI client (MCP)',
        ]);

        Passport::useClientModel(OAuthClient::class);

        Passport::tokensExpireIn(now()->addHour());
        Passport::refreshTokensExpireIn(now()->addDays(90));

        Passport::authorizationView(function (array $parameters): Response {
            /** @var User $user */
            $user = $parameters['user'];

            // Same rule as the Filament panel: no access before the e-mail address is verified.
            if (! $user->hasVerifiedEmail()) {
                return redirect()->guest(route('filament.app.auth.email-verification.prompt'));
            }

            return response()->view('passport.authorize', $parameters);
        });
    }
}
