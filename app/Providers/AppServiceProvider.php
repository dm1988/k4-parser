<?php

namespace App\Providers;

use App\Models\CrewBidCredentialVault;
use App\Models\RememberToken;
use App\Models\User;
use App\Services\Auth\DeviceRememberUserProvider;
use App\Services\CrewBids\CrewBidOperationGuard;
use App\Services\CrewBids\CrewBidSecretStore;
use App\Services\CrewBids\CrewBidVaultService;
use App\Services\Schedule\FlightTrackerUrlGenerator;
use App\Services\Schedule\ScheduleExtractionFiles;
use Illuminate\Auth\Events\CurrentDeviceLogout;
use Illuminate\Auth\Events\Failed;
use Illuminate\Auth\Events\Login;
use Illuminate\Auth\Events\Logout;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Auth\Events\Validated;
use Illuminate\Auth\Recaller;
use Illuminate\Auth\SessionGuard;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Contracts\Foundation\Application;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\DevCommands;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\View;
use Illuminate\Support\ServiceProvider;
use Illuminate\Support\Str;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->scoped(FlightTrackerUrlGenerator::class);
        $this->app->scoped(CrewBidOperationGuard::class);
        $this->app->scoped(CrewBidVaultService::class);
        $this->app->scoped(CrewBidSecretStore::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        DevCommands::artisan('queue:listen crew-bid-refreshes --queue=crew-bid-refreshes --tries=1 --timeout=240', 'bids');
        DevCommands::artisan('queue:listen schedule-extractions --queue=schedule-extractions --tries=3 --timeout=240', 'extractions');

        Model::shouldBeStrict(! $this->app->isProduction());
        Auth::provider('device_remember', fn (Application $app, array $config): DeviceRememberUserProvider => new DeviceRememberUserProvider($app['hash'], $config['model']));
        RateLimiter::for('crew-bid-vault', fn (Request $request): array => [
            Limit::perMinute(5)->by('user:'.$request->user()?->id),
            Limit::perMinute(20)->by('ip:'.$request->ip()),
        ]);
        RateLimiter::for('schedule-api-sign-in', fn (Request $request): array => [
            Limit::perMinute(5)->by('account:'.Str::transliterate(Str::lower((string) $request->string('email'))).'|'.$request->ip()),
            Limit::perMinute(20)->by('ip:'.$request->ip()),
        ]);
        RateLimiter::for('schedule-api-submissions', fn (Request $request): Limit => Limit::perMinute(10)->by('user:'.$request->user()?->id));
        RateLimiter::for('schedule-api-reads', fn (Request $request): Limit => Limit::perMinute(60)->by('user:'.$request->user()?->id));
        RateLimiter::for('airport-lookup', fn (Request $request): Limit => Limit::perMinute(60)->by('ip:'.$request->ip()));
        View::composer('components.crew-bids.portal-credentials', function (\Illuminate\View\View $view): void {
            $user = request()->user();
            $connection = ['connected' => false, 'unlocked' => false, 'hint' => null];
            if (config('crew_bids.vault.enabled') && request()->hasSession() && $user instanceof User && $user->canUseCrewBids()) {
                $connection = app(CrewBidVaultService::class)->status($user, request()->session());
            }
            $view->with('connection', $connection);
        });

        User::updating(function (User $user): void {
            if ($user->isDirty(['password', 'role', 'is_active', 'crew_bids_access', 'email', 'email_verified_at']) || $this->employeeIdentityChanged($user)) {
                $user->crew_bid_credential_epoch = Str::random(32);
            }
        });
        User::updated(function (User $user): void {
            if (($user->wasChanged('password') && ! app(CrewBidVaultService::class)->preservesPasswordVault($user)) || $this->employeeIdentityChanged($user)) {
                CrewBidCredentialVault::query()->where('user_id', $user->id)->delete();
            }
            if ($user->wasChanged('password')) {
                RememberToken::query()->where('user_id', $user->id)->delete();
                $user->tokens()->delete();
            }
            if ($user->wasChanged('password') && app(CrewBidVaultService::class)->loginRehashOwner === $user->id) {
                app(CrewBidVaultService::class)->loginRehashOwner = null;
            }
        });
        User::deleting(function (User $user): void {
            app(ScheduleExtractionFiles::class)->purgeFor($user);
            $user->tokens()->delete();
        });
        Event::listen(Validated::class, function (Validated $event): void {
            if ($event->user instanceof User) {
                app(CrewBidVaultService::class)->loginRehashOwner = $event->user->id;
            }
        });
        Event::listen([Login::class, Failed::class], function (): void {
            app(CrewBidVaultService::class)->loginRehashOwner = null;
        });
        Event::listen(Logout::class, function (Logout $event): void {
            if ($event->user instanceof User && request()->hasSession()) {
                app(CrewBidVaultService::class)->lock(request()->session(), $event->user->id);
            }
        });
        Event::listen([Logout::class, CurrentDeviceLogout::class], function (Logout|CurrentDeviceLogout $event): void {
            if ($event->user instanceof User) {
                $this->revokeSigningOutDevice($event->user, $event->guard);
            }
        });
        Event::listen(PasswordReset::class, function (PasswordReset $event): void {
            CrewBidCredentialVault::query()->where('user_id', $event->user->getAuthIdentifier())->delete();
        });

        Gate::define('use-schedule-extractor', fn (User $user): bool => $user->canUseScheduleExtractor());
        Gate::define('use-schedule-api', fn (User $user): bool => $user->canUseScheduleApi());
        Gate::define('export-schedule-extractor-duty', fn (User $user): bool => $user->canExportScheduleExtractorDuty());
        Gate::define('use-flight-release', fn (User $user): bool => $user->canUseFlightRelease());
        Gate::define('use-pilot-schedule', fn (User $user): bool => $user->canUsePilotSchedule());
        Gate::define('use-crew-bids', fn (User $user): bool => $user->canUseCrewBids());
        Gate::define('manage-crew-bids', fn (User $user): bool => $user->canUseCrewBids() && $user->isAdmin());
    }

    /**
     * Signing out ends "remember me" for this browser only: its token row, known from this request
     * or from the remember cookie it sent, is deleted, and every other browser keeps its own.
     */
    private function revokeSigningOutDevice(User $user, string $guardName): void
    {
        $user->deviceRememberRecord()?->delete();
        $guard = Auth::guard($guardName);
        $cookie = $guard instanceof SessionGuard ? request()->cookies->get($guard->getRecallerName()) : null;

        if (! is_string($cookie)) {
            return;
        }

        $recaller = new Recaller($cookie);

        if ($recaller->valid() && (string) $recaller->id() === (string) $user->getAuthIdentifier()) {
            $user->rememberTokens()->where('token_hash', RememberToken::hashToken($recaller->token()))->delete();
        }
    }

    /**
     * A first link is not a change: a saved connection for another employee is already refused on use.
     */
    private function employeeIdentityChanged(User $user): bool
    {
        $original = $user->getOriginal('crew_bid_employee_number');

        return ($original !== null && $original !== $user->crew_bid_employee_number)
            || ($user->getOriginal('crew_bid_employee_verified_at') !== null && $user->crew_bid_employee_verified_at === null);
    }
}
