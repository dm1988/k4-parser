<?php

namespace App\Actions\CrewBids;

use App\Models\BidPackage;
use App\Services\CrewBids\MonthlyBidList;
use App\Services\CrewBids\ParseBidDocuments;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/** @phpstan-import-type Workbook from MonthlyBidList */
class ImportBidPackage
{
    public function __construct(private ParseBidDocuments $parser, private MonthlyBidList $monthlyLists) {}

    /** @param list<UploadedFile> $files Package files, which may include the monthly bid list. */
    public function handle(array $files, ?int $draftId = null, ?UploadedFile $monthlyList = null): BidPackage
    {
        Gate::authorize('manage-crew-bids');
        $uploads = [...$files, $monthlyList];

        try {
            Validator::make(['files' => $files], [
                'files' => ['required', 'array', 'min:1', 'max:4'],
                'files.*' => ['required', 'file', 'mimes:pdf,xlsx', 'extensions:pdf,xlsx', 'max:12288'],
            ])->validate();

            if ($draftId !== null) {
                Gate::authorize('update', BidPackage::query()->findOrFail($draftId));
            }
            $this->limitImports('files');
            [$files, $monthlyList] = $this->separateMonthlyList($files, $monthlyList);
            $data = $this->parser->parse($files);
            $workbook = $monthlyList === null ? null : $this->readMonthlyList($monthlyList, $data['period']);

            return DB::transaction(function () use ($data, $draftId, $workbook): BidPackage {
                if ($draftId !== null) {
                    $draft = BidPackage::query()->lockForUpdate()->findOrFail($draftId);
                    Gate::authorize('update', $draft);
                    if (BidPackage::query()->whereKeyNot($draftId)->where('fingerprint', $data['fingerprint'])->exists()) {
                        throw ValidationException::withMessages(['files' => 'These files already belong to another package. Open that package instead.']);
                    }
                    $draft->update($data);

                } else {
                    $draft = BidPackage::query()->firstOrCreate(['fingerprint' => $data['fingerprint']], $data + ['imported_by' => Auth::id()]);
                    if ($draft->published_at === null) {
                        Gate::authorize('update', $draft);
                    }
                }

                if ($workbook !== null) {
                    $this->monthlyLists->storeWorkbook($workbook);
                }

                return $draft;
            });
        } finally {
            foreach ($uploads as $file) {
                if ($file instanceof TemporaryUploadedFile) {
                    $file->delete();
                }
            }
        }
    }

    public function attachMonthlyList(BidPackage $package, UploadedFile $file): void
    {
        Gate::authorize('view', $package);

        try {
            $this->limitImports('monthlyList');
            $workbook = $this->readMonthlyList($file, $package->period);

            DB::transaction(function () use ($package, $workbook): void {
                $current = BidPackage::query()->lockForUpdate()->findOrFail($package->id);
                Gate::authorize('view', $current);
                if ($current->period !== $workbook['period']) {
                    throw ValidationException::withMessages(['monthlyList' => 'The package month changed. Reopen the package and try again.']);
                }
                $this->monthlyLists->storeWorkbook($workbook);
            });
        } finally {
            if ($file instanceof TemporaryUploadedFile) {
                $file->delete();
            }
        }
    }

    /**
     * @param  list<UploadedFile>  $files
     * @return array{list<UploadedFile>, UploadedFile|null}
     */
    private function separateMonthlyList(array $files, ?UploadedFile $monthlyList): array
    {
        $packageFiles = [];
        foreach ($files as $file) {
            if (strtolower($file->getClientOriginalExtension()) !== 'xlsx' || ! $this->monthlyLists->recognizes($file->getPathname())) {
                $packageFiles[] = $file;

                continue;
            }
            if ($monthlyList !== null) {
                throw ValidationException::withMessages(['files' => 'Import only one Monthly Bid List workbook per package.']);
            }
            $monthlyList = $file;
        }

        return [$packageFiles, $monthlyList];
    }

    /** @return Workbook */
    private function readMonthlyList(UploadedFile $file, string $period): array
    {
        Validator::make(['monthlyList' => $file], [
            'monthlyList' => ['required', 'file', 'mimes:xlsx', 'extensions:xlsx', 'max:12288'],
        ])->validate();

        return $this->monthlyLists->readWorkbook($file->getPathname(), $period);
    }

    private function limitImports(string $field): void
    {
        $key = 'bid-import:'.Auth::id();
        if (RateLimiter::tooManyAttempts($key, 5)) {
            throw ValidationException::withMessages([$field => 'Please wait a minute before importing again.']);
        }
        RateLimiter::hit($key, 60);
    }
}
