<?php

namespace Tests\Feature;

use App\Mail\FlightPlanBriefUpdateAnnouncement;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;
use Tests\TestCase;

class SendFlightPlanBriefUpdateAnnouncementCommandTest extends TestCase
{
    use RefreshDatabase;

    private const string GUARD_KEY = 'mailings:flight-plan-brief-update:queued';

    protected function setUp(): void
    {
        parent::setUp();

        Cache::forget(self::GUARD_KEY);
        config(['features.flight_release.enabled' => true, 'features.flight_release.for_all_users' => true]);
    }

    protected function tearDown(): void
    {
        Cache::forget(self::GUARD_KEY);

        parent::tearDown();
    }

    public function test_full_send_queues_subscribed_users_with_their_own_unsubscribe_links_and_blocks_a_repeat(): void
    {
        $this->travelTo('2026-12-04 12:00:00');
        Mail::fake();
        $first = User::factory()->create(['name' => 'First Pilot']);
        $second = User::factory()->create(['name' => 'Second Pilot']);
        User::factory()->optedOutOfMarketingEmails()->create();
        User::factory()->unverified()->create();
        User::factory()->inactive()->create();

        $this->artisan('mail:flight-plan-brief-update', ['--all' => true])
            ->expectsTable(['Audience', 'Users'], [
                ['Subscribed with Flight Plan Brief access', 2],
                ['Excluded: unsubscribed from product updates', 1],
                ['Excluded: no Flight Plan Brief access', 1],
            ])
            ->expectsConfirmation('Queue the Flight Plan Brief update for 2 users?', 'yes')
            ->assertSuccessful();

        Mail::assertQueued(FlightPlanBriefUpdateAnnouncement::class, 2);
        foreach ([$first, $second] as $index => $user) {
            $message = Mail::queued(FlightPlanBriefUpdateAnnouncement::class)->values()[$index];

            $this->assertTrue($message->hasTo($user->email));
            $this->assertSame($user->name, $message->recipientName);
            $this->assertSame($user->marketingEmailUnsubscribeUrl(), $message->unsubscribeUrl);
            $this->assertSame('broadcasts', $message->queue);
            $this->assertTrue($message->delay->equalTo(now()->addSeconds($index * 4)));
        }

        $this->artisan('mail:flight-plan-brief-update', ['--all' => true])->assertFailed();
        Mail::assertQueued(FlightPlanBriefUpdateAnnouncement::class, 2);
    }

    public function test_full_send_reaches_only_admins_while_flight_plan_brief_is_limited_to_admins(): void
    {
        config(['features.flight_release.for_all_users' => false]);
        Mail::fake();
        $admin = User::factory()->admin()->create();
        User::factory()->create();

        $this->artisan('mail:flight-plan-brief-update', ['--all' => true])
            ->expectsConfirmation('Queue the Flight Plan Brief update for 1 user?', 'yes')
            ->assertSuccessful();

        Mail::assertQueued(FlightPlanBriefUpdateAnnouncement::class, fn (FlightPlanBriefUpdateAnnouncement $message): bool => $message->hasTo($admin->email));
        Mail::assertQueued(FlightPlanBriefUpdateAnnouncement::class, 1);
    }

    public function test_review_copy_uses_the_matching_accounts_unsubscribe_link(): void
    {
        Mail::fake();
        $user = User::factory()->create(['name' => 'Review Pilot', 'email' => 'review@example.com']);

        $this->artisan('mail:flight-plan-brief-update', ['--email' => 'review@example.com'])->assertSuccessful();
        $this->artisan('mail:flight-plan-brief-update', ['--email' => 'outside@example.com'])->assertSuccessful();

        Mail::assertQueued(FlightPlanBriefUpdateAnnouncement::class, fn (FlightPlanBriefUpdateAnnouncement $message): bool => $message->hasTo('review@example.com')
            && $message->unsubscribeUrl === $user->marketingEmailUnsubscribeUrl());
        Mail::assertQueued(FlightPlanBriefUpdateAnnouncement::class, fn (FlightPlanBriefUpdateAnnouncement $message): bool => $message->hasTo('outside@example.com')
            && $message->unsubscribeUrl === null);
        $this->assertFalse(Cache::has(self::GUARD_KEY));
    }

    public function test_missing_invalid_or_conflicting_options_queue_nothing(): void
    {
        Mail::fake();

        $this->artisan('mail:flight-plan-brief-update')->assertFailed();
        $this->artisan('mail:flight-plan-brief-update', ['--email' => 'invalid'])->assertFailed();
        $this->artisan('mail:flight-plan-brief-update', ['--email' => 'review@example.com', '--all' => true])->assertFailed();

        Mail::assertNothingQueued();
    }

    public function test_declined_full_send_queues_nothing_and_leaves_the_send_available(): void
    {
        Mail::fake();
        User::factory()->create();

        $this->artisan('mail:flight-plan-brief-update', ['--all' => true])
            ->expectsConfirmation('Queue the Flight Plan Brief update for 1 user?', 'no')
            ->assertSuccessful();

        Mail::assertNothingQueued();
        $this->assertFalse(Cache::has(self::GUARD_KEY));
    }
}
