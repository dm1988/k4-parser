<?php

namespace App\Filament\Resources\BidPackages;

use App\Actions\CrewBids\ImportBidPackage;
use App\Actions\CrewBids\ImportPortalBidPackage;
use App\Actions\CrewBids\PublishBidPackage;
use App\Filament\Resources\BidPackages\Pages\ListBidPackages;
use App\Filament\Resources\BidPackages\Pages\ViewBidPackage;
use App\Filament\Resources\BidPackages\Schemas\BidPackageInfolist;
use App\Filament\Resources\BidPackages\Tables\BidPackagesTable;
use App\Models\BidPackage;
use App\Models\User;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\Pages\Page;
use Filament\Resources\Pages\ViewRecord;
use Filament\Resources\Resource;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Table;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Throwable;
use UnitEnum;

class BidPackageResource extends Resource
{
    protected static ?string $model = BidPackage::class;

    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentDuplicate;

    protected static string|UnitEnum|null $navigationGroup = 'K4 Bids';

    protected static ?string $recordTitleAttribute = 'source_revision';

    public static function getNavigationBadge(): ?string
    {
        $drafts = BidPackage::query()->whereNull('published_at')->count();

        return $drafts === 0 ? null : (string) $drafts;
    }

    public static function getNavigationBadgeColor(): string
    {
        return 'warning';
    }

    public static function getNavigationBadgeTooltip(): string
    {
        return 'Unpublished drafts';
    }

    public static function status(BidPackage $package): string
    {
        return match (true) {
            $package->archived_at !== null => 'Archived',
            $package->published_at !== null => 'Published',
            default => 'Draft',
        };
    }

    public static function statusColor(string $status): string
    {
        return match ($status) {
            'Published' => 'success',
            'Draft' => 'warning',
            default => 'gray',
        };
    }

    public static function infolist(Schema $schema): Schema
    {
        return BidPackageInfolist::configure($schema);
    }

    public static function table(Table $table): Table
    {
        return BidPackagesTable::configure($table);
    }

    public static function importAction(bool $replace = false): Action
    {
        return Action::make($replace ? 'replaceSources' : 'import')
            ->label($replace ? 'Replace draft sources' : 'Import package')
            ->authorize(fn (?BidPackage $record): bool => $replace ? Gate::allows('update', $record) : Gate::allows('create', BidPackage::class))
            ->modalDescription('Upload a Lines PDF, Trips PDF or Overview XLSX, up to 12 MB each. You can add the optional Monthly Bid List XLSX for both fleets to the same upload. All sources must match the bid month. Replacing draft sources requires the full set of package files you want to keep.')
            ->modalSubmitActionLabel('Prepare preview')
            ->schema(fn (Schema $schema): Schema => $schema->model(BidPackage::class)->components([
                FileUpload::make('files')
                    ->label('Package files')
                    ->multiple()
                    ->required()
                    ->minFiles(1)
                    ->maxFiles(4)
                    ->maxSize(12288)
                    ->acceptedFileTypes(['application/pdf', 'application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
                    ->rules(['extensions:pdf,xlsx'])
                    ->preventFilePathTampering()
                    ->disk('local')
                    ->visibility('private')
                    ->storeFiles(false)
                    ->previewable(false),
            ]))
            ->action(function (array $data, ?BidPackage $record, Page $livewire, Action $action) use ($replace): void {
                $form = $livewire->getSchema((string) $livewire->getMountedActionSchemaName());
                try {
                    $package = app(ImportBidPackage::class)->handle(array_values($data['files']), $replace ? $record?->id : null);
                } catch (ValidationException $exception) {
                    $path = $form->getStatePath();
                    $form->fill(['files' => []]);
                    throw ValidationException::withMessages(collect($exception->errors())->mapWithKeys(fn (array $messages, string $key): array => [$path.'.'.($key === 'monthlyList' ? 'files' : $key) => $messages])->all());
                } catch (AuthorizationException $exception) {
                    throw $exception;
                } catch (Throwable $exception) {
                    report($exception);
                    $form->fill(['files' => []]);
                    Notification::make()->danger()->title('Import failed')->body('The current package is unchanged. Check the source files and try again.')->send();
                    $action->halt();

                    return;
                }
                $isDraft = $package->published_at === null;
                Notification::make()->success()->title($isDraft ? 'Draft ready for review' : 'These files are already published')->send();
                $livewire->redirect(static::getUrl('view', ['record' => $package, ...($isDraft ? ['action' => 'publish'] : [])]));
            });
    }

    public static function publishAction(): Action
    {
        return Action::make('publish')
            ->label('Publish')
            ->icon(Heroicon::OutlinedCheckCircle)
            ->authorize('publish')
            ->requiresConfirmation()
            ->modalHeading(fn (BidPackage $record): string => "Publish B{$record->fleet} {$record->period}?")
            ->modalDescription(fn (BidPackage $record): string => self::publishSummary($record).' Publishing makes it available to eligible crew. Corrections after publication require a new revision. Saved bid lists will not be migrated automatically.')
            ->modalSubmitActionLabel('Publish now')
            ->modalCancelActionLabel('Keep as draft')
            ->action(function (BidPackage $record, Page $livewire): void {
                app(PublishBidPackage::class)->handle($record->id, (int) Auth::id());
                Notification::make()->success()->title("B{$record->fleet} {$record->period} published")->send();
                if ($livewire instanceof ViewRecord) {
                    $livewire->redirect(static::getUrl('view', ['record' => $record]));
                }
            });
    }

    private static function publishSummary(BidPackage $package): string
    {
        $missing = array_keys(array_filter($package->payload['coverage'] ?? [], fn (bool $imported): bool => ! $imported));

        return sprintf('%s: %s, %s.%s', $package->source_revision,
            Str::plural('line', count($package->payload['lines'] ?? []), prependCount: true),
            Str::plural('trip', count($package->payload['trips'] ?? []), prependCount: true),
            $missing === [] ? '' : ' Not imported: '.implode(', ', array_map(ucfirst(...), $missing)).'.');
    }

    public static function monthlyListUpload(): FileUpload
    {
        return FileUpload::make('monthlyList')
            ->label('Monthly Bid List XLSX')
            ->maxSize(12288)
            ->acceptedFileTypes(['application/vnd.openxmlformats-officedocument.spreadsheetml.sheet'])
            ->rules(['extensions:xlsx'])
            ->preventFilePathTampering()
            ->disk('local')
            ->visibility('private')
            ->storeFiles(false)
            ->previewable(false);
    }

    public static function fetchPortalAction(): Action
    {
        return Action::make('fetchPortal')
            ->label('Fetch from CrewBids')
            ->authorize(fn (): bool => Gate::allows('create', BidPackage::class))
            ->modalDescription('Fetch the public Lines PDF, Trips PDF and Overview workbook for one fleet and bid month. If the Monthly Bid List XLSX is available, fill any missing roster for either fleet. A complete first release publishes automatically. Changed package files create a draft for review.')
            ->modalSubmitActionLabel('Fetch package')
            ->schema([
                TextInput::make('period')
                    ->label('Bid month')
                    ->default(fn (): string => now('UTC')->addMonth()->format('Y-m'))
                    ->placeholder('YYYY-MM')
                    ->required()
                    ->rules(['regex:/\A\d{4}-(0[1-9]|1[0-2])\z/']),
                Select::make('fleet')
                    ->options(['747' => 'B747', '777' => 'B777'])
                    ->default('777')
                    ->required(),
            ])
            ->action(function (array $data, Action $action): void {
                $owner = Auth::user();
                if (! $owner instanceof User) {
                    throw new AuthorizationException;
                }
                Gate::authorize('create', BidPackage::class);

                try {
                    $status = app(ImportPortalBidPackage::class)->handle($data['period'], $data['fleet'], $owner);
                } catch (AuthorizationException $exception) {
                    throw $exception;
                } catch (Throwable $exception) {
                    report($exception);
                    Notification::make()->danger()->title('Portal import failed')
                        ->body('The portal files could not be validated or downloaded. Existing packages are unchanged.')->send();
                    $action->halt();

                    return;
                }

                $notification = match ($status) {
                    'published' => Notification::make()->success()->title('Package published')->body('The complete first release is available to eligible crew.'),
                    'revision_held' => Notification::make()->warning()->title('Revision held for review')->body('Changed portal files created a draft. Review it before publishing.'),
                    'unchanged' => Notification::make()->success()->title('Package unchanged')->body('These portal files are already imported.'),
                    'missing' => Notification::make()->warning()->title('Package not available yet')->body('One or more required portal files are missing. No package was changed.'),
                };
                $notification->send();
            });
    }

    public static function getPages(): array
    {
        return [
            'index' => ListBidPackages::route('/'),
            'view' => ViewBidPackage::route('/{record}'),
        ];
    }
}
