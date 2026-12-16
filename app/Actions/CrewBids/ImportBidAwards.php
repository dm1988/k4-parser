<?php

namespace App\Actions\CrewBids;

use App\Models\BidAwardReport;
use App\Models\BidPackage;
use App\Services\CrewBids\ParseBidAwards;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Arr;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class ImportBidAwards
{
    public const int MAX_FILES = 4;

    public function __construct(private ParseBidAwards $parser) {}

    /**
     * Match each PDF to a published package by its own month and fleet, then import all of the files or none of them.
     *
     * @param  list<UploadedFile>  $files
     * @param  list<int>  $packageIds  Revisions to use where a month and fleet has more than one.
     * @return Collection<int, BidAwardReport>
     */
    public function handle(array $files, array $packageIds = [], string $source = 'upload'): Collection
    {
        Gate::authorize('manage-crew-bids');
        Validator::make(['awardFiles' => $files], [
            'awardFiles' => ['required', 'array', 'max:'.self::MAX_FILES],
            'awardFiles.*' => ['required', 'file', 'mimes:pdf', 'extensions:pdf', 'max:12288'],
        ])->validate();
        $key = 'bid-award-import:'.Auth::id();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages(['awardFiles' => 'Please wait a minute before importing awards again.']);
        }
        RateLimiter::hit($key, 60);

        $packages = BidPackage::query()->whereNotNull('published_at')->whereNull('archived_at')->get(['id', 'period', 'fleet']);
        $imports = [];
        $errors = [];
        foreach ($files as $file) {
            try {
                $parsed = $this->parser->parse($file->getPathname());
                $imports[] = [
                    'package_id' => $this->matchPackage($packages, $packageIds, $parsed['period'], $parsed['fleet'])->id,
                    'fingerprint' => hash('sha256', 'bid-awards:v1:'.hash_file('sha256', $file->getPathname())),
                    'parsed' => $parsed,
                ];
            } catch (ValidationException $exception) {
                foreach (Arr::flatten($exception->errors()) as $message) {
                    $errors[] = $file->getClientOriginalName().' — '.$message;
                }
            }
        }
        if ($errors !== []) {
            throw ValidationException::withMessages(['awardFiles' => $errors]);
        }
        if (array_diff($packageIds, array_column($imports, 'package_id')) !== []) {
            throw ValidationException::withMessages(['package_ids' => 'Every selected revision must match the month and fleet of an uploaded PDF.']);
        }

        return DB::transaction(fn (): Collection => (new Collection(array_map(
            static fn (array $import): BidAwardReport => BidAwardReport::query()->firstOrCreate([
                'bid_package_id' => $import['package_id'],
                'fingerprint' => $import['fingerprint'],
            ], $import['parsed'] + ['imported_by' => Auth::id(), 'source' => $source]),
            $imports,
        )))->unique());
    }

    /**
     * @param  Collection<int, BidPackage>  $packages
     * @param  list<int>  $packageIds
     */
    private function matchPackage(Collection $packages, array $packageIds, string $period, string $fleet): BidPackage
    {
        $label = $period.' B'.$fleet;
        $revisions = $packages->where('period', $period)->where('fleet', $fleet);
        if ($revisions->isEmpty()) {
            throw ValidationException::withMessages(['awardFiles' => 'No published '.$label.' schedule package is available. Publish it first, then retry.']);
        }
        $selected = $revisions->whereIn('id', $packageIds);
        if ($selected->count() > 1) {
            throw ValidationException::withMessages(['awardFiles' => 'Select only one '.$label.' schedule revision.']);
        }
        if ($selected->isEmpty() && $revisions->count() > 1) {
            throw ValidationException::withMessages(['awardFiles' => $label.' has more than one published schedule revision. Select the one matching these awards.']);
        }

        return $selected->first() ?? $revisions->firstOrFail();
    }
}
