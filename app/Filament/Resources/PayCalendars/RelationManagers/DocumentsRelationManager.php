<?php

namespace App\Filament\Resources\PayCalendars\RelationManagers;

use App\Actions\PayAudit\PublishPayCalendarDocument;
use App\Actions\PayAudit\StorePayCalendarDocument;
use App\Models\PayCalendar;
use App\Models\PayCalendarDocument;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Textarea;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/**
 * Source PDF versions for one calendar. Uploads stay private until published, and a replaced PDF
 * stays on record. The PDF is stored as uploaded; nothing reads its contents.
 */
class DocumentsRelationManager extends RelationManager
{
    protected static string $relationship = 'documents';

    protected static ?string $title = 'Calendar PDFs';

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('original_name')
            ->defaultSort('id', 'desc')
            ->description('Pilots can open the latest published PDF from the pay audit. Uploading a PDF does not change the payroll months; publish those in the Payroll months tab.')
            ->columns([
                TextColumn::make('original_name')->label('File'),
                TextColumn::make('sha256')->label('SHA-256')->formatStateUsing(fn (PayCalendarDocument $record): string => $record->shortDigest())->tooltip(fn (PayCalendarDocument $record): string => $record->sha256),
                TextColumn::make('size_bytes')->label('Size')->formatStateUsing(fn (int $state): string => number_format($state / 1024, 0).' KB'),
                TextColumn::make('created_at')->label('Uploaded')->dateTime(),
                TextColumn::make('published_at')->label('Published')->dateTime()->placeholder('Not published'),
                TextColumn::make('publication_reason')->label('Reason')->placeholder('—')->wrap(),
            ])
            ->headerActions([
                Action::make('upload')
                    ->label('Upload PDF')
                    ->icon(Heroicon::OutlinedArrowUpTray)
                    ->authorize(fn (): bool => Gate::allows('update', $this->calendar()))
                    ->schema([
                        FileUpload::make('file')->label('Payroll calendar PDF')->required()->maxSize(StorePayCalendarDocument::MAX_KILOBYTES)
                            ->acceptedFileTypes(['application/pdf'])->rules(['extensions:pdf'])->preventFilePathTampering()
                            ->disk('local')->visibility('private')->storeFiles(false)->previewable(false),
                    ])
                    ->action(function (array $data, StorePayCalendarDocument $store, Action $action): void {
                        $file = $data['file'];

                        try {
                            abort_unless($file instanceof TemporaryUploadedFile, 422);
                            $store->handle($this->admin(), $this->calendar(), $file);
                        } catch (ValidationException $exception) {
                            Notification::make()->danger()->title('Not uploaded')->body((string) collect($exception->errors())->flatten()->first())->send();
                            $action->halt();

                            return;
                        } finally {
                            if ($file instanceof TemporaryUploadedFile) {
                                $file->delete();
                            }
                        }

                        Notification::make()->success()->title('PDF uploaded')->body('Check it, then publish it to make it available to pilots.')->send();
                    }),
            ])
            ->recordActions([
                Action::make('open')
                    ->label('Open')
                    ->icon(Heroicon::OutlinedEye)
                    ->url(fn (PayCalendarDocument $record): string => route('audits.pay.calendars.show', $record))
                    ->openUrlInNewTab(),
                Action::make('publish')
                    ->label('Publish')
                    ->icon(Heroicon::OutlinedCheckBadge)
                    ->visible(fn (PayCalendarDocument $record): bool => ! $record->isPublished())
                    ->authorize(fn (PayCalendarDocument $record): bool => Gate::allows('update', $record))
                    ->schema(fn (): array => [
                        Textarea::make('reason')
                            ->label($this->hasPublishedDocument() ? 'Reason for replacing the published PDF' : 'Note (optional)')
                            ->required($this->hasPublishedDocument())
                            ->maxLength(500),
                    ])
                    ->action(function (array $data, PayCalendarDocument $record, PublishPayCalendarDocument $publish, Action $action): void {
                        try {
                            $publish->handle($this->admin(), $record, $data['reason'] ?? null);
                        } catch (ValidationException $exception) {
                            Notification::make()->danger()->title('Not published')->body((string) collect($exception->errors())->flatten()->first())->send();
                            $action->halt();

                            return;
                        }

                        Notification::make()->success()->title('PDF published')->send();
                    }),
            ]);
    }

    private function hasPublishedDocument(): bool
    {
        return $this->calendar()->documents()->whereNotNull('published_at')->exists();
    }

    private function calendar(): PayCalendar
    {
        $calendar = $this->getOwnerRecord();
        abort_unless($calendar instanceof PayCalendar, 404);

        return $calendar;
    }

    private function admin(): User
    {
        $user = auth()->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
