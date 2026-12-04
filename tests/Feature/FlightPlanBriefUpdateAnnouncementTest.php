<?php

namespace Tests\Feature;

use App\Mail\FlightPlanBriefUpdateAnnouncement;
use Illuminate\Mail\SendQueuedMailable;
use Tests\TestCase;

class FlightPlanBriefUpdateAnnouncementTest extends TestCase
{
    private const string UNSUBSCRIBE_URL = 'https://k4.example.test/email/unsubscribe/7?signature=abc123';

    public function test_it_announces_faster_briefs_delay_reporting_and_the_task_overview(): void
    {
        $message = new FlightPlanBriefUpdateAnnouncement('Taylor User', self::UNSUBSCRIBE_URL);

        $message->assertSeeInHtml('Hi Taylor,');
        $message->assertSeeInHtml('Scanned pages attached to your release load noticeably faster');
        $message->assertSeeInHtml('Delay reporting.');
        $message->assertSeeInHtml('Your release, organized by task');
        $message->assertSeeInText('Weight & Balance with planned weights against structural limits');
        $message->assertSeeInHtml(route('flight-release.index'));
        $message->assertDontSeeInText('Logbook');
        $message->assertDontSeeInText('Bids');
        $message->assertDontSeeInText('New Year');
        $this->assertSame('Flight Plan Brief loads scanned pages faster, and delay reports build as the delay happens', $message->envelope()->subject);
    }

    public function test_html_shows_the_delay_overview_mel_and_weight_and_balance_images_while_text_leaves_them_out(): void
    {
        $message = new FlightPlanBriefUpdateAnnouncement('Taylor', self::UNSUBSCRIBE_URL);

        $message->assertSeeInOrderInHtml([
            'src="'.asset('images/email/07-delay-report-flow.gif').'"',
            'Your release, organized by task',
            'src="'.asset('images/email/01-overview.png').'"',
            'src="'.asset('images/email/02-mels.png').'"',
            'src="'.asset('images/email/03-weight-and-balance.png').'"',
            'Open K4 Extractor',
        ], false);
        $message->assertSeeInHtml('alt="Delay reporting on a phone:', false);
        $message->assertDontSeeInText('<img', false);
        $message->assertDontSeeInText('images/email');
    }

    public function test_each_copy_carries_the_recipients_unsubscribe_link_and_one_click_headers(): void
    {
        $message = new FlightPlanBriefUpdateAnnouncement('Taylor', self::UNSUBSCRIBE_URL);

        $message->assertSeeInHtml(self::UNSUBSCRIBE_URL);
        $this->assertSame([
            'List-Unsubscribe' => '<'.self::UNSUBSCRIBE_URL.'>',
            'List-Unsubscribe-Post' => 'List-Unsubscribe=One-Click',
        ], $message->headers()->text);
    }

    public function test_a_copy_without_an_account_links_to_profile_preferences_without_unsubscribe_headers(): void
    {
        $message = new FlightPlanBriefUpdateAnnouncement('Dave');

        $message->assertSeeInHtml(route('profile.edit').'#email-preferences');
        $this->assertSame([], $message->headers()->text);
    }

    public function test_it_retries_failed_delivery(): void
    {
        $queuedMailable = new SendQueuedMailable(new FlightPlanBriefUpdateAnnouncement('Taylor'));

        $this->assertSame(5, $queuedMailable->tries);
        $this->assertSame([60, 120, 300, 600], $queuedMailable->backoff());
    }
}
