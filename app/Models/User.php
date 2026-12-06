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
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;
use Illuminate\Support\Carbon;

/** @property Carbon|null $email_verification_otp_expires_at */
#[Fillable(['name', 'email', 'airline_iata_code', 'airline_icao_code', 'flight_tracker_preference', 'crew_bid_seat_preference', 'fleet_id', 'crew_bids_access', 'crew_pay_settings', 'email_verified_at', 'password', 'remember_token', 'role', 'is_active', 'has_bought_coffee', 'last_admin_login_at', 'stripe_id', 'pm_type', 'pm_last_four', 'trial_ends_at'])]
#[Hidden(['password', 'remember_token', 'email_verification_otp_hash', 'crew_pay_settings', 'crew_bid_employee_number', 'crew_bid_credential_epoch'])]
class User extends Authenticatable implements FilamentUser, MustVerifyEmail
{
    /** @use HasFactory<UserFactory> */
    use HasFactory;

    use Notifiable;

    protected $attributes = [
        'airline_iata_code' => null,
        'airline_icao_code' => null,
        'flight_tracker_preference' => FlightTracker::FlightAware->value,
        'crew_bid_seat_preference' => 'FO',
        'fleet_id' => null,
        'crew_bid_employee_number' => null,
        'crew_bid_employee_verified_at' => null,
        'crew_bid_credential_epoch' => '',
        'has_bought_coffee' => false,
    ];

    /**
     * @return array{
     *     email_verified_at: 'datetime',
     *     email_verification_otp_expires_at: 'datetime',
     *     is_active: 'boolean',
     *     crew_bids_access: 'boolean',
     *     has_bought_coffee: 'boolean',
     *     password: 'hashed',
     *     crew_pay_settings: 'encrypted:array',
     *     crew_bid_employee_number: 'encrypted',
     *     crew_bid_employee_verified_at: 'immutable_datetime'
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
            'crew_pay_settings' => 'encrypted:array',
            'crew_bid_employee_number' => 'encrypted',
            'crew_bid_employee_verified_at' => 'immutable_datetime',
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

    /** @return HasOne<FlightPlanResult, $this> */
    public function flightPlanResult(): HasOne
    {
        return $this->hasOne(FlightPlanResult::class);
    }

    /** @return HasMany<FlightDelay, $this> */
    public function flightDelays(): HasMany
    {
        return $this->hasMany(FlightDelay::class);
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

    /** @return HasMany<FlightReleaseRevision, $this> */
    public function flightReleaseRevisions(): HasMany
    {
        return $this->hasMany(FlightReleaseRevision::class);
    }

    /** @return HasMany<LogbookEntry, $this> */
    public function logbookEntries(): HasMany
    {
        return $this->hasMany(LogbookEntry::class);
    }

    /**
     * The pilot's current fleet, set in their profile.
     *
     * @return BelongsTo<Fleet, $this>
     */
    public function fleet(): BelongsTo
    {
        return $this->belongsTo(Fleet::class);
    }

    /** @return HasMany<PayAuditRun, $this> */
    public function payAuditRuns(): HasMany
    {
        return $this->hasMany(PayAuditRun::class);
    }

    /** @return HasMany<PayAuditInput, $this> */
    public function payAuditInputs(): HasMany
    {
        return $this->hasMany(PayAuditInput::class);
    }

    /** @return HasMany<LogbookImport, $this> */
    public function logbookImports(): HasMany
    {
        return $this->hasMany(LogbookImport::class);
    }

    public function canUseCrewBids(): bool
    {
        return $this->is_active
            && $this->hasVerifiedEmail()
            && (bool) config('features.crew_bids.enabled', true)
            && ($this->crew_bids_access || $this->isAdmin());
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

    /**
     * Saving a release to the timeline needs both the brief workspace and the persistent
     * schedule it links into.
     */
    public function canSaveFlightReleases(): bool
    {
        return $this->canUseFlightRelease() && $this->canUsePilotSchedule();
    }

    /**
     * The logbook follows the pilot schedule cohort and has its own switch, so it can be
     * withdrawn without affecting Plan.
     */
    public function canUsePilotLogbook(): bool
    {
        return (bool) config('features.pilot_logbook.enabled', true) && $this->canUsePilotSchedule();
    }

    /**
     * The pay audit reads the confirmed logbook, so it follows the logbook cohort and has its own
     * switch and cohort: every logbook user when `for_all_users` is on, otherwise administrators.
     */
    public function canUsePayAudit(): bool
    {
        return $this->canUsePilotLogbook() && $this->canUseConfiguredFeature(
            enabled: (bool) config('features.pay_audit.enabled', true),
            forAllUsers: (bool) config('features.pay_audit.for_all_users', false),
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
