<?php

namespace Tests\Unit;

use App\Models\User;
use Illuminate\Support\Facades\Config;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class UserModelTest extends TestCase
{
    #[Test]
    public function it_has_the_expected_fillable_attributes_for_user_fields(): void
    {
        $user = new User;

        $this->assertSame([
            'name',
            'email',
            'airline_iata_code',
            'airline_icao_code',
            'flight_tracker_preference',
            'crew_bid_seat_preference',
            'crew_bid_fleet_preference',
            'crew_bid_default_goals',
            'crew_bids_access',
            'crew_pay_settings',
            'email_verified_at',
            'password',
            'remember_token',
            'role',
            'is_active',
            'has_bought_coffee',
            'last_admin_login_at',
            'stripe_id',
            'pm_type',
            'pm_last_four',
            'trial_ends_at',
        ], $user->getFillable());
    }

    #[Test]
    public function it_resolves_feature_access_from_config_role_and_email_verification(): void
    {
        Config::set('features.flight_release.enabled', true);
        Config::set('features.flight_release.for_all_users', false);
        Config::set('features.schedule_extractor.enabled', true);
        Config::set('features.schedule_extractor.for_all_users', true);
        Config::set('features.schedule_extractor.duty_export_for_all_users', false);

        $admin = new User([
            'role' => 'admin',
            'email_verified_at' => now(),
        ]);
        $user = new User([
            'role' => 'user',
            'email_verified_at' => now(),
        ]);
        $unverifiedAdmin = new User(['role' => 'admin']);
        $unverifiedUser = new User(['role' => 'user']);

        $this->assertTrue($admin->canUseFlightRelease());
        $this->assertFalse($user->canUseFlightRelease());
        $this->assertFalse($unverifiedAdmin->canUseFlightRelease());
        $this->assertFalse($unverifiedUser->canUseFlightRelease());

        Config::set('features.flight_release.for_all_users', true);

        $this->assertTrue($user->canUseFlightRelease());
        $this->assertFalse($unverifiedUser->canUseFlightRelease());

        Config::set('features.flight_release.enabled', false);

        $this->assertFalse($admin->canUseFlightRelease());
        $this->assertFalse($user->canUseFlightRelease());
        $this->assertTrue($admin->canUseScheduleExtractor());
        $this->assertTrue($user->canUseScheduleExtractor());
        $this->assertFalse($unverifiedAdmin->canUseScheduleExtractor());
        $this->assertFalse($unverifiedUser->canUseScheduleExtractor());
        $this->assertTrue($admin->canExportScheduleExtractorDuty());
        $this->assertFalse($user->canExportScheduleExtractorDuty());
    }
}
