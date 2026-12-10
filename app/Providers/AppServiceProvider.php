<?php

namespace App\Providers;

use Carbon\CarbonImmutable;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;
use Illuminate\Validation\Rules\Password;
use Laravel\Passport\Passport;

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
        $this->configureDefaults();
        $this->configureOAuth();
        $this->configureRateLimiting();
    }

    /**
     * Every recipe import is a paid AI call, so one account can only start
     * so many. The limits sit far above what a person importing by hand does.
     */
    protected function configureRateLimiting(): void
    {
        RateLimiter::for('recipe-import', function (Request $request): array {
            $account = $request->user()?->getAuthIdentifier() ?? $request->ip();

            $tooMany = fn (): RedirectResponse => back()->withErrors([
                'url' => 'Je importeert te veel recepten achter elkaar. Probeer het later opnieuw.',
                'text' => 'Je importeert te veel recepten achter elkaar. Probeer het later opnieuw.',
            ]);

            return [
                Limit::perMinute(10)->by('minute:'.$account)->response($tooMany),
                Limit::perHour(100)->by('hour:'.$account)->response($tooMany),
            ];
        });
    }

    /**
     * OAuth for the MCP server (routes/ai.php): Claude registers itself as a
     * client and the user approves it on this page while signed in.
     */
    protected function configureOAuth(): void
    {
        Passport::tokensCan([
            'mcp:use' => 'Je kookboek gebruiken: recepten zoeken, lezen, toevoegen en aanpassen.',
        ]);

        Passport::authorizationView(fn (array $parameters) => view('mcp.authorize', $parameters));
    }

    /**
     * Configure default behaviors for production-ready applications.
     */
    protected function configureDefaults(): void
    {
        Date::use(CarbonImmutable::class);

        DB::prohibitDestructiveCommands(
            app()->isProduction(),
        );

        Password::defaults(fn (): ?Password => app()->isProduction()
            ? Password::min(12)
                ->mixedCase()
                ->letters()
                ->numbers()
                ->symbols()
                ->uncompromised()
            : null,
        );
    }
}
