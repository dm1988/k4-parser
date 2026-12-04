<?php

namespace Tests\Feature;

use App\Mail\FlightPlanBriefUpdateAnnouncement;
use Illuminate\Mail\SendQueuedMailable;
use Tests\TestCase;

class FlightPlanBriefUpdateAnnouncementTest extends TestCase
{
    private const string UNSUBSCRIBE_URL = 'https://k4.example.test/email/unsubscribe/7?signature=abc123';

    public function test_it_announces_faster_briefs_and_delay_reporting_with_a_sample_report(): void
    {
        $message = new FlightPlanBriefUpdateAnnouncement('Taylor User', self::UNSUBSCRIBE_URL);

        $message->assertSeeInHtml('Hi Taylor,');
        $message->assertSeeInHtml('Scanned pages load noticeably faster.');
        $message->assertSeeInHtml('Pages already read in a recent release load almost immediately.');
        $message->assertSeeInHtml('New: Delay reporting');
        $message->assertSeeInText('Delay duration: 42 min (entered delay start/end interval)');
        $message->assertSeeInHtml(route('flight-release.index'));
        $message->assertDontSeeInText('Logbook');
        $message->assertDontSeeInText('Bids');
        $message->assertDontSeeInText('New Year');
        $this->assertSame('Flight Plan Brief loads scanned pages faster, and delay reports build as the delay happens', $message->envelope()->subject);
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
