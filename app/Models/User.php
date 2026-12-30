<?php

namespace App\Models;

use App\Enums\FlightTracker;
use App\Notifications\VerifyEmailWithOtp;
use Database\Factories\UserFactory;
use Filament\Models\Contracts\FilamentUser;
use Filament\Panel;
use Illuminate\Contracts\Auth\MustVerifyEmail;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Hidden;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\URL;
use Laravel\Sanctum\HasApiTokens;
use Laravel\Sanctum\PersonalAccessToken;

/** @property Carbon|null $email_verification_otp_expires_at */
#[Fillable(['name', 'email', 'airline_iata_code', 'airline_icao_code', 'flight_tracker_preference', 'crew_bid_seat_preference', 'crew_bid_fleet_preference', 'crew_bid_default_goals', 'crew_bids_access', 'crew_pay_settings', 'email_verified_at', 'password', 'remember_token', 'role', 'is_active', 'has_bought_coffee', 'last_admin_login_at', 'stripe_id', 'pm_type', 'pm_last_four', 'trial_ends_at'])]
#[Hidden(['password', 'remember_token', 'email_verification_otp_hash', 'crew_pay_settings', 'crew_bid_employee_number', 'crew_bid_credential_epoch'])]
class User extends Authenticatable implements FilamentUser, MustVerifyEmail
{
    /** @use HasApiTokens<PersonalAccessToken> */
    use HasApiTokens;

    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use Notifiable;

    /** This browser's "remember me" token in plain text, held only for the current request. */
    private ?string $deviceRememberToken = null;

    /** The stored row for this browser's "remember me" token, when this request knows it. */
    private ?RememberToken $deviceRememberRecord = null;

    protected $attributes = [
        'airline_iata_code' => null,
        'airline_icao_code' => null,
        'flight_tracker_preference' => FlightTracker::FlightAware->value,
        'crew_bid_seat_preference' => 'FO',
        'crew_bid_fleet_preference' => '777',
        'crew_bid_employee_number' => null,
        'crew_bid_employee_verified_at' => null,
        'crew_bid_credential_epoch' => '',
        'has_bought_coffee' => false,
        'marketing_emails_opted_out_at' => null,
    ];

    /**
     * @return array{
     *     email_verified_at: 'datetime',
     *     email_verification_otp_expires_at: 'datetime',
     *     is_active: 'boolean',
     *     crew_bids_access: 'boolean',
     *     has_bought_coffee: 'boolean',
     *     password: 'hashed',
     *     crew_bid_default_goals: 'array',
     *     crew_pay_settings: 'encrypted:array',
     *     crew_bid_employee_number: 'encrypted',
     *     crew_bid_employee_verified_at: 'immutable_datetime',
     *     marketing_emails_opted_out_at: 'immutable_datetime'
     * }
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'email_verification_otp_expires_at' => 'datetime',
            'is_active' => 'boolean',
            'crew_bids_access' => 'boolean',
            'has_bought_coffee' => 'boolean',
            'password' => 'hashed',
            'crew_bid_default_goals' => 'array',
            'crew_pay_settings' => 'encrypted:array',
            'crew_bid_employee_number' => 'encrypted',
            'crew_bid_employee_verified_at' => 'immutable_datetime',
            'marketing_emails_opted_out_at' => 'immutable_datetime',
        ];
    }

    public function sendEmailVerificationNotification(): void
    {
        $otp = (string) random_int(100000, 999999);

        $this->forceFill([
            'email_verification_otp_hash' => self::hashEmailVerificationOtp($otp),
            'email_verification_otp_expires_at' => now()->addMinutes(15),
        ])->save();

        $this->notify(new VerifyEmailWithOtp($otp));
    }

    /**
     * Product update and announcement emails go only to users who have not opted out.
     * Account, security, and verification messages are not affected.
     */
    public function receivesMarketingEmails(): bool
    {
        return $this->marketing_emails_opted_out_at === null;
    }

    /**
     * Stops product update emails, keeping the time of the first opt-out.
     */
    public function optOutOfMarketingEmails(): void
    {
        if ($this->receivesMarketingEmails()) {
            $this->forceFill(['marketing_emails_opted_out_at' => now()])->save();
        }
    }

    public function optInToMarketingEmails(): void
    {
        $this->forceFill(['marketing_emails_opted_out_at' => null])->save();
    }

    /**
     * A permanent signed link that unsubscribes this user without signing in, so links in
     * earlier emails keep working.
     */
    public function marketingEmailUnsubscribeUrl(): string
    {
        return URL::signedRoute('email-preferences.unsubscribe', ['user' => $this->getKey()]);
    }

    public static function hashEmailVerificationOtp(string $otp): string
    {
        return hash_hmac('sha256', $otp, (string) config('app.key'));
    }

    public function canAccessPanel(Panel $panel): bool
    {
        if ($panel->getId() !== 'admin') {
            return false;
        }

        return $this->is_active
            && $this->email_verified_at !== null
            && $this->isAdmin();
    }

    public function isAdmin(): bool
    {
        return in_array($this->role, ['admin', 'super_admin'], true);
    }

    /** @return HasMany<ExtractRequest, $this> */
    public function extractRequests(): HasMany
    {
        return $this->hasMany(ExtractRequest::class);
    }

    /** @return HasMany<ScheduleExtraction, $this> */
    public function scheduleExtractions(): HasMany
    {
        return $this->hasMany(ScheduleExtraction::class);
    }

    /** @return HasOne<FlightPlanResult, $this, FlightPlanResult|null> */
    public function flightPlanResult(): HasOne
    {
        return $this->hasOne(FlightPlanResult::class);
    }

    /** @return HasMany<FlightDelay, $this> */
    public function flightDelays(): HasMany
    {
        return $this->hasMany(FlightDelay::class);
    }

    /** @return HasMany<RememberToken, $this> */
    public function rememberTokens(): HasMany
    {
        return $this->hasMany(RememberToken::class);
    }

    /**
     * The "remember me" token of the browser making this request. Each browser has its own, kept in
     * `remember_tokens`, so the shared `remember_token` column is not used.
     */
    public function getRememberToken(): ?string
    {
        return $this->deviceRememberToken;
    }

    /**
     * @phpstan-param mixed $value The token provider may pass a non-string value to clear the token.
     */
    public function setRememberToken(mixed $value): void
    {
        $this->deviceRememberToken = is_string($value) && $value !== '' ? $value : null;
    }

    /**
     * Ties this request to one browser's stored "remember me" token.
     */
    public function useDeviceRememberToken(#[\SensitiveParameter] string $token, RememberToken $record): void
    {
        $this->deviceRememberToken = $token;
        $this->deviceRememberRecord = $record;
    }

    public function deviceRememberRecord(): ?RememberToken
    {
        return $this->deviceRememberRecord;
    }

    /** @return HasMany<PilotFlightLeg, $this> */
    public function pilotFlightLegs(): HasMany
    {
        return $this->hasMany(PilotFlightLeg::class);
    }

    /** @return HasMany<ScheduleActivity, $this> */
    public function scheduleActivities(): HasMany
    {
        return $this->hasMany(ScheduleActivity::class);
    }

    /** @return HasMany<ScheduleTrip, $this> */
    public function scheduleTrips(): HasMany
    {
        return $this->hasMany(ScheduleTrip::class);
    }

    /** @return HasMany<ScheduleImport, $this> */
    public function scheduleImports(): HasMany
    {
        return $this->hasMany(ScheduleImport::class);
    }

    public function canUseCrewBids(): bool
    {
        return $this->is_active
            && $this->hasVerifiedEmail()
            && (bool) config('features.crew_bids.enabled', true)
            && ($this->crew_bids_access || $this->isAdmin());
    }

    /** The bid seat and fleet shown under the user's name, such as "First Officer · B777". */
    public function crewBidPositionLabel(): string
    {
        return ($this->crew_bid_seat_preference === 'CA' ? __('Captain') : __('First Officer')).' · B'.$this->crew_bid_fleet_preference;
    }

    public function canUseFlightRelease(): bool
    {
        if (! $this->hasVerifiedEmail()) {
            return false;
        }

        return $this->canUseConfiguredFeature(
            enabled: (bool) config('features.flight_release.enabled', true),
            forAllUsers: (bool) config('features.flight_release.for_all_users', false),
        );
    }

    public function canUseScheduleExtractor(): bool
    {
        if (! $this->hasVerifiedEmail()) {
            return false;
        }

        return $this->canUseConfiguredFeature(
            enabled: (bool) config('features.schedule_extractor.enabled', false),
            forAllUsers: (bool) config('features.schedule_extractor.for_all_users', false),
        );
    }

    /** The iPhone API is rechecked on every request, so deactivating an account takes effect at once. */
    public function canUseScheduleApi(): bool
    {
        return $this->is_active && $this->canUseScheduleExtractor();
    }

    /**
     * The persistent pilot schedule is released to an enabled cohort: every verified user when
     * `for_all_users` is on, otherwise administrators only.
     */
    public function canUsePilotSchedule(): bool
    {
        if (! $this->is_active || ! $this->hasVerifiedEmail()) {
            return false;
        }

        return $this->canUseConfiguredFeature(
            enabled: (bool) config('features.pilot_schedule.enabled', true),
            forAllUsers: (bool) config('features.pilot_schedule.for_all_users', false),
        );
    }

    public function canExportScheduleExtractorDuty(): bool
    {
        return $this->canUseConfiguredFeature(
            enabled: (bool) config('features.schedule_extractor.enabled', true),
            forAllUsers: (bool) config('features.schedule_extractor.duty_export_for_all_users', false),
        );
    }

    private function canUseConfiguredFeature(bool $enabled, bool $forAllUsers): bool
    {
        if (! $enabled) {
            return false;
        }

        return $forAllUsers || $this->isAdmin();
    }
}
