<?php

namespace Tests\Feature;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MarketingEmailPreferencesTest extends TestCase
{
    use RefreshDatabase;

    public function test_opening_the_unsubscribe_link_asks_for_confirmation_without_unsubscribing(): void
    {
        $user = User::factory()->create(['email' => 'pilot@example.com']);

        $response = $this->get($user->marketingEmailUnsubscribeUrl());

        $response->assertOk()
            ->assertSeeText('Unsubscribe from product updates?')
            ->assertSeeText('pilot@example.com will stop receiving')
            ->assertSee('action="'.e($user->marketingEmailUnsubscribeUrl()).'"', false);
        $this->assertTrue($user->fresh()->receivesMarketingEmails());
    }

    public function test_confirming_or_one_click_unsubscribe_opts_out_and_keeps_the_first_opt_out_time(): void
    {
        $this->travelTo('2026-12-04 12:00:00');
        $user = User::factory()->create();

        $this->post($user->marketingEmailUnsubscribeUrl())->assertOk()->assertSeeText('You’re unsubscribed');
        $this->travelTo('2026-12-05 12:00:00');
        $this->post($user->marketingEmailUnsubscribeUrl(), ['List-Unsubscribe' => 'One-Click'])->assertOk();

        $this->assertSame('2026-12-04 12:00:00', $user->fresh()->marketing_emails_opted_out_at?->format('Y-m-d H:i:s'));
        $this->get($user->marketingEmailUnsubscribeUrl())->assertOk()->assertSeeText('You’re unsubscribed');
    }

    public function test_unsigned_or_altered_unsubscribe_links_are_rejected(): void
    {
        $user = User::factory()->create();
        $other = User::factory()->create();
        $alteredUrl = str_replace('/email/unsubscribe/'.$user->id.'?', '/email/unsubscribe/'.$other->id.'?', $user->marketingEmailUnsubscribeUrl());

        $this->get(route('email-preferences.unsubscribe', $user))->assertForbidden();
        $this->post($alteredUrl)->assertForbidden();

        $this->assertTrue($other->fresh()->receivesMarketingEmails());
        $this->assertTrue($user->fresh()->receivesMarketingEmails());
    }

    public function test_pilots_turn_product_updates_off_and_back_on_from_their_profile(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user)->patch(route('profile.email-preferences.update'), ['marketing_emails' => '0'])
            ->assertRedirect(route('profile.edit').'#email-preferences');
        $this->assertFalse($user->fresh()->receivesMarketingEmails());
        $this->get(route('profile.edit'))->assertOk()->assertSee('<section id="email-preferences">', false);

        $this->patch(route('profile.email-preferences.update'), ['marketing_emails' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue($user->fresh()->receivesMarketingEmails());
    }

    public function test_profile_preference_rejects_a_missing_or_non_boolean_value(): void
    {
        $user = User::factory()->optedOutOfMarketingEmails()->create();

        $this->actingAs($user)->patch(route('profile.email-preferences.update'), ['marketing_emails' => 'maybe'])
            ->assertSessionHasErrors(['marketing_emails' => 'The marketing emails field must be true or false.']);
        $this->patch(route('profile.email-preferences.update'))->assertSessionHasErrors('marketing_emails');

        $this->assertFalse($user->fresh()->receivesMarketingEmails());
    }

    public function test_guests_can_not_change_profile_email_preferences(): void
    {
        $this->patch(route('profile.email-preferences.update'), ['marketing_emails' => '0'])->assertRedirect(route('login'));
    }

    public function test_unsubscribe_links_do_not_expire(): void
    {
        $user = User::factory()->create();
        $url = $user->marketingEmailUnsubscribeUrl();

        $this->travelTo(now()->addYears(2));

        $this->get($url)->assertOk()->assertSeeText('Unsubscribe from product updates?');
    }
}
