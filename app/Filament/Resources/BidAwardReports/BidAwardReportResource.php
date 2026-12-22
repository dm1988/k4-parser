<?php

namespace App\Filament\Resources\BidAwardReports;

use App\Actions\CrewBids\ImportBidAwards;
use App\Filament\Resources\BidAwardReports\Pages\ListBidAwardReports;
use App\Filament\Resources\BidAwardReports\Tables\BidAwardReportsTable;
use App\Models\BidAwardReport;
use App\Models\BidPackage;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Resources\Resource;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Throwable;
use UnitEnum;

class BidAwardReportResource extends Resource
{
    protected static ?string $model = BidAwardReport::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedTrophy;

    protected static string|UnitEnum|null $navigationGroup = 'K4 Bids';

    protected static ?string $navigationLabel = 'Awards';

    protected static ?string $modelLabel = 'award report';

    public static function table(Table $table): Table
    {
        return BidAwardReportsTable::configure($table);
    }

    public static function importAction(): Action
    {
        return Action::make('importAwards')->label('Upload awards PDFs')
            ->authorize(fn (): bool => Gate::allows('manage-crew-bids'))
            ->modalDescription('Upload the original B747 and B777 awards PDFs together, up to '.ImportBidAwards::MAX_FILES.' files of 12 MB each. The month and fleet are read from each PDF and matched to its published schedule package. If any file cannot be matched, nothing is imported. A corrected report creates a separate selectable revision.')
            ->schema([
                FileUpload::make('awardFiles')->label('Awards PDFs')->multiple()->required()->maxFiles(ImportBidAwards::MAX_FILES)->maxSize(12288)
                    ->acceptedFileTypes(['application/pdf'])->rules(['extensions:pdf'])->preventFilePathTampering()
                    ->disk('local')->visibility('private')->storeFiles(false)->previewable(false)->showAllValidationMessages(),
                Select::make('package_ids')->label('Schedule package revisions')->multiple()->searchable()
                    ->helperText('Only needed when a month and fleet has more than one published revision.')
                    ->options(fn (): array => BidPackage::query()->whereNotNull('published_at')->whereNull('archived_at')->orderByDesc('period')->orderByDesc('id')->get(['id', 'period', 'fleet', 'source_revision'])
                        ->mapWithKeys(fn (BidPackage $package): array => [$package->id => $package->period.' · B'.$package->fleet.' · '.$package->source_revision.' (#'.$package->id.')'])->all()),
            ])
            ->action(function (array $data, ImportBidAwards $importer, Action $action, Page $livewire): void {
                Gate::authorize('manage-crew-bids');
                $form = $livewire->getSchema((string) $livewire->getMountedActionSchemaName());
                $files = array_values($data['awardFiles']);
                $packageIds = array_map(intval(...), array_values($data['package_ids'] ?? []));
                try {
                    $reports = $importer->handle($files, $packageIds);
                } catch (ValidationException $exception) {
                    $path = $form->getStatePath();
                    $form->fill(['package_ids' => $packageIds, 'awardFiles' => []]);
                    throw ValidationException::withMessages(collect($exception->errors())->mapWithKeys(fn (array $messages, string $key): array => [$path.'.'.$key => $messages])->all());
                } catch (AuthorizationException $exception) {
                    throw $exception;
                } catch (Throwable $exception) {
                    report($exception);
                    $form->fill(['package_ids' => $packageIds, 'awardFiles' => []]);
                    Notification::make()->danger()->title('Awards import failed')->body('Existing reports are unchanged. Check the PDFs, then retry.')->send();
                    $action->halt();

                    return;
                } finally {
                    foreach ($files as $file) {
                        if ($file instanceof TemporaryUploadedFile) {
                            $file->delete();
                        }
                    }
                }
                Notification::make()->success()->title('Awards imported')
                    ->body('Available in the K4 Bids package selector: '.$reports->map(fn (BidAwardReport $report): string => $report->period.' · B'.$report->fleet.' · Report #'.$report->id)->implode(', ').'.')->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBidAwardReports::route('/'),
        ];
    }
}
