<?php

namespace App\Actions\CrewBids;

use App\Exceptions\BidPortalException;
use App\Models\BidPackage;
use App\Models\BidSubmission;
use App\Models\BidWorkspace;
use App\Models\User;
use App\Services\CrewBids\StoreSubmittedBidSnapshot;
use App\Services\CrewBids\SubmitPortalBid;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use SensitiveParameter;

class ReviewBidSubmission
{
    // The session guard expires after 270 seconds and each HTTP request times out after 20 seconds.
    private const int SEND_RECOVERY_SECONDS = 300;

    public function __construct(private SubmitPortalBid $portal, private StoreSubmittedBidSnapshot $snapshots) {}

    public function pending(User $user, BidPackage $package): ?BidSubmission
    {
        return BidSubmission::query()->where('user_id', $user->id)
            ->whereIn('bid_workspace_id', BidWorkspace::query()->where('user_id', $user->id)
                ->whereIn('bid_package_id', BidPackage::query()->where('period', $package->period)->select('id'))->select('id'))
            ->whereIn('status', ['sending', 'unknown'])->latest('attempted_at')->latest('id')->first();
    }

    public function isSending(BidSubmission $submission): bool
    {
        return $submission->status === 'sending'
            && ($submission->attempted_at === null || $submission->attempted_at->gt(now()->subSeconds(self::SEND_RECOVERY_SECONDS)));
    }

    public function workspace(User $user, BidPackage $package, string $seat): BidWorkspace
    {
        Gate::forUser($user)->authorize('use-crew-bids');
        abort_unless(config('crew_bids.submission.enabled'), 404);
        abort_unless(in_array($seat, ['CA', 'FO'], true), 404);
        abort_unless($package->published_at !== null && $package->archived_at === null, 404);

        return BidWorkspace::query()->where('user_id', $user->id)->where('bid_package_id', $package->id)->where('seat', $seat)->firstOrFail();
    }

    public function handle(User $user, BidPackage $package, string $seat, int $revision, #[SensitiveParameter] string $employee, #[SensitiveParameter] string $password): BidSubmission
    {
        $workspace = $this->workspace($user, $package, $seat);
        $this->validateWorkspace($workspace, $package, $revision);
        if ($this->pending($user, $package) !== null) {
            throw new BidPortalException('A submission for this bid month needs a status check before starting another submission.');
        }
        $review = $this->portal->review($employee, $password, $workspace->selections);
        $this->context($review, $package, $seat);
        $review += ['workspace_revision' => $workspace->revision, 'workspace_hash' => $this->workspaceHash($workspace, $package),
            'selections' => $workspace->selections, 'local_revision' => $package->source_revision,
            'local_package_fingerprint' => $package->fingerprint,
            'local_payload_hash' => hash('sha256', json_encode($package->payload, JSON_THROW_ON_ERROR))];
        $package->refresh();
        $workspace = $this->workspace($user, $package, $seat);
        $this->validateWorkspace($workspace, $package, $revision);
        if (! hash_equals($review['workspace_hash'], $this->workspaceHash($workspace, $package))) {
            throw new BidPortalException('Your saved list changed during the portal comparison. Start a fresh review.');
        }

        return BidSubmission::query()->create(['user_id' => $user->id, 'bid_workspace_id' => $workspace->id,
            'review' => $review, 'status' => 'reviewed', 'expires_at' => now()->addMinutes(10)]);
    }

    public function submit(User $user, BidSubmission $submission, #[SensitiveParameter] string $employee, #[SensitiveParameter] string $password): BidSubmission
    {
        $this->authorize($user, $submission);
        if ($submission->status !== 'reviewed' || $submission->expires_at->isPast()) {
            throw new BidPortalException('This review expired or has already been used. Refresh the status or start a fresh review.');
        }
        $review = $submission->review;
        $workspace = BidWorkspace::query()->where('user_id', $user->id)->findOrFail($submission->bid_workspace_id);
        $package = BidPackage::query()->findOrFail($workspace->bid_package_id);
        $this->workspace($user, $package, $workspace->seat);
        $this->validateWorkspace($workspace, $package, $review['workspace_revision']);
        $this->assertBinding($workspace, $package, $review);

        $snapshotHash = $this->snapshots->packageHash($package);
        $result = $this->portal->submit($employee, $password, $review, function () use ($user, $submission, $review): void {
            DB::transaction(function () use ($user, $submission, $review): void {
                $lockedUser = User::query()->lockForUpdate()->findOrFail($user->id);
                $this->authorize($lockedUser, $submission);
                $workspace = BidWorkspace::query()->lockForUpdate()->where('user_id', $user->id)->findOrFail($submission->bid_workspace_id);
                $package = BidPackage::query()->lockForUpdate()->findOrFail($workspace->bid_package_id);
                if ($this->pending($lockedUser, $package) !== null) {
                    throw new BidPortalException('Another submission for this bid month requires a status check first.');
                }
                $this->workspace($lockedUser, $package, $workspace->seat);
                $this->validateWorkspace($workspace, $package, $review['workspace_revision']);
                $this->assertBinding($workspace, $package, $review);
                $claimed = BidSubmission::query()->whereKey($submission->id)->where('status', 'reviewed')
                    ->where('expires_at', '>', now())->update(['status' => 'sending', 'attempted_at' => now()]);
                if ($claimed !== 1) {
                    throw new BidPortalException('This review was already used or expired. Check its status before trying again.');
                }
                BidSubmission::query()->where('user_id', $user->id)->whereKeyNot($submission->id)
                    ->where('status', 'reviewed')->update(['status' => 'stale']);
            });
        });
        $updated = BidSubmission::query()->whereKey($submission->id)->where('status', 'sending')
            ->update(['status' => $result['status'], 'reconciled_at' => $result['status'] === 'matched' ? now() : null]);
        if ($updated === 1) {
            $this->retainReport($user, $package, $workspace->seat, $employee, $result, $snapshotHash, $submission->id);
        }

        return $submission->refresh();
    }

    public function reconcile(User $user, BidSubmission $submission, #[SensitiveParameter] string $employee, #[SensitiveParameter] string $password): BidSubmission
    {
        $this->authorize($user, $submission);
        $submission->refresh();
        if ($this->isSending($submission)) {
            throw new BidPortalException('This submission is still running. Reload its status before checking the portal.');
        }
        if ($submission->status === 'sending') {
            BidSubmission::query()->whereKey($submission->id)->where('status', 'sending')
                ->update(['status' => 'unknown']);
            $submission->refresh();
        }
        if ($submission->status !== 'unknown') {
            throw new BidPortalException('Only an unknown submission needs a fresh report check.');
        }
        $workspace = BidWorkspace::query()->where('user_id', $user->id)->findOrFail($submission->bid_workspace_id);
        $package = BidPackage::query()->findOrFail($workspace->bid_package_id);
        $snapshotHash = $this->snapshots->packageHash($package);
        $attemptId = $this->snapshots->attemptId($user, $package, $workspace->seat);
        $result = $this->portal->reconcile($employee, $password, $submission->review);
        $updated = BidSubmission::query()->whereKey($submission->id)->where('status', 'unknown')
            ->update(['status' => $result['status'], 'reconciled_at' => now()]);
        if ($updated === 1 && ($submission->review['local_payload_hash'] ?? null) === hash('sha256', json_encode($package->payload, JSON_THROW_ON_ERROR))
            && ($submission->review['local_package_fingerprint'] ?? null) === $package->fingerprint
            && ($submission->review['local_revision'] ?? null) === $package->source_revision) {
            $this->retainReport($user, $package, $workspace->seat, $employee, $result, $snapshotHash, $attemptId);
        }

        return $submission->refresh();
    }

    public function authorize(User $user, BidSubmission $submission): void
    {
        Gate::forUser($user)->authorize('use-crew-bids');
        abort_unless(config('crew_bids.submission.enabled'), 404);
        abort_unless($submission->user_id === $user->id, 404);
    }

    /** @param array<string, mixed> $result */
    private function retainReport(User $user, BidPackage $package, string $seat, #[SensitiveParameter] string $employee, array $result, string $hash, ?string $attemptId): void
    {
        if (! isset($result['report'], $result['check_id'], $result['started_at'], $result['checked_at'])) {
            return;
        }
        try {
            $this->snapshots->store($user, $package, $seat, $employee, $result['report'], $result['check_id'],
                CarbonImmutable::parse($result['started_at']), CarbonImmutable::parse($result['checked_at']), $hash, 'submission_readback', $attemptId);
        } catch (BidPortalException) {
            // An obsolete comparison must not change the write-attempt audit or retry guard.
        }
    }

    private function validateWorkspace(BidWorkspace $workspace, BidPackage $package, int $revision): void
    {
        if ($workspace->revision !== $revision || $workspace->selections === []) {
            throw new BidPortalException('Save your bid list and reopen submission before continuing.');
        }
        if (BidPackage::query()->where('period', $package->period)->where('fleet', $package->fleet)
            ->whereNotNull('published_at')->whereNull('archived_at')->where('id', '>', $package->id)->exists()) {
            throw new BidPortalException('Review the newer published package revision before submitting.');
        }
        $lines = $package->payload['lines'];
        foreach ($workspace->selections as $id) {
            if (! isset($lines[$id]) || (int) ($lines[$id][$workspace->seat === 'CA' ? 'captains' : 'first_officers'] ?? 0) < 1) {
                throw new BidPortalException('A saved choice is unavailable for this package and seat. Review your list.');
            }
        }
    }

    /** @param array<string, mixed> $review */
    private function context(array $review, BidPackage $package, string $seat): void
    {
        if ($review['context']['period'] !== $package->period || $review['context']['fleet'] !== $package->fleet || $review['context']['seat'] !== $seat) {
            throw new BidPortalException('Your authenticated portal month, fleet or seat does not match this saved bid list.');
        }
    }

    /** @param array<string, mixed> $review */
    private function assertBinding(BidWorkspace $workspace, BidPackage $package, array $review): void
    {
        if (! hash_equals($review['workspace_hash'], $this->workspaceHash($workspace, $package))) {
            throw new BidPortalException('The saved bid list or package changed. Start a fresh review.');
        }
    }

    private function workspaceHash(BidWorkspace $workspace, BidPackage $package): string
    {
        return hash('sha256', json_encode([$workspace->id, $workspace->revision, $workspace->selections, $workspace->seat,
            $package->id, $package->fingerprint, $package->source_revision, $package->payload], JSON_THROW_ON_ERROR));
    }
}
