<?php

namespace App\Console\Commands;

use App\Mail\FlightPlanBriefUpdateAnnouncement;
use App\Models\User;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Mail;

class SendFlightPlanBriefUpdateAnnouncement extends Command
{
    protected $signature = 'mail:flight-plan-brief-update
        {--email= : Queue one review copy to a specific address}
        {--all : Queue the update for subscribed users who can open Flight Plan Brief}';

    protected $description = 'Review or queue the Flight Plan Brief speed and delay reporting update';

    private const string GUARD_KEY = 'mailings:flight-plan-brief-update:queued';

    public function handle(): int
    {
        $email = $this->option('email');
        $sendToAll = (bool) $this->option('all');

        if ($email && $sendToAll) {
            $this->error('Choose either --email for a review copy or --all for the full send.');

            return self::FAILURE;
        }

        if ($email) {
            return $this->queueReviewCopy((string) $email);
        }

        if (! $sendToAll) {
            $this->error('Specify --email=address@example.com or --all.');

            return self::FAILURE;
        }

        if (Cache::has(self::GUARD_KEY)) {
            $this->error('The Flight Plan Brief update was already queued.');

            return self::FAILURE;
        }

        $audience = $this->audience();
        $recipientCount = count($audience['recipients']);

        $this->table(['Audience', 'Users'], [
            ['Subscribed with Flight Plan Brief access', $recipientCount],
            ['Excluded: unsubscribed from product updates', $audience['unsubscribed']],
            ['Excluded: no Flight Plan Brief access', $audience['withoutAccess']],
        ]);

        if ($recipientCount === 0) {
            $this->warn('No eligible users were found.');

            return self::SUCCESS;
        }

        $recipientLabel = $recipientCount === 1 ? 'user' : 'users';

        if (! $this->confirm("Queue the Flight Plan Brief update for {$recipientCount} {$recipientLabel}?")) {
            $this->warn('Send cancelled.');

            return self::SUCCESS;
        }

        foreach ($audience['recipients'] as $index => $user) {
            $message = (new FlightPlanBriefUpdateAnnouncement((string) $user->name, $user->marketingEmailUnsubscribeUrl()))
                ->onQueue('broadcasts')
                ->delay(now()->addSeconds($index * 4));

            Mail::to($user)->queue($message);
        }

        Cache::forever(self::GUARD_KEY, now()->toIso8601String());

        $this->info("Queued {$recipientCount} individual Flight Plan Brief update emails.");

        return self::SUCCESS;
    }

    /**
     * A review copy to an account address uses that account's name and unsubscribe link,
     * so the preview matches what the user would receive.
     */
    private function queueReviewCopy(string $email): int
    {
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $this->error('The review email address is invalid.');

            return self::FAILURE;
        }

        $user = User::query()->where('email', $email)->first();

        Mail::to($email)->queue(new FlightPlanBriefUpdateAnnouncement(
            $user === null ? 'Dave' : (string) $user->name,
            $user?->marketingEmailUnsubscribeUrl(),
        ));
        $this->info("Review copy queued for {$email}.");

        return self::SUCCESS;
    }

    /**
     * Active users with an email address, split into recipients and the users excluded
     * because they unsubscribed or cannot open Flight Plan Brief.
     *
     * @return array{recipients: list<User>, unsubscribed: int, withoutAccess: int}
     */
    private function audience(): array
    {
        $audience = ['recipients' => [], 'unsubscribed' => 0, 'withoutAccess' => 0];

        User::query()
            ->where('is_active', true)
            ->whereNotNull('email')
            ->where('email', '!=', '')
            ->chunkById(100, function ($users) use (&$audience): void {
                foreach ($users as $user) {
                    match (true) {
                        ! $user->receivesMarketingEmails() => $audience['unsubscribed']++,
                        ! $user->canUseFlightRelease() => $audience['withoutAccess']++,
                        default => $audience['recipients'][] = $user,
                    };
                }
            });

        return $audience;
    }
}
