<?php

namespace App\Filament\Resources\PayCalendars\RelationManagers;

use App\Actions\PayAudit\PublishCompensationPeriod;
use App\Models\CompensationPeriod;
use App\Models\CompensationPeriodRevision;
use App\Models\PayCalendar;
use App\Models\User;
use Filament\Actions\Action;
use Filament\Actions\CreateAction;
use Filament\Actions\DeleteAction;
use Filament\Actions\EditAction;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Notifications\Notification;
use Filament\Resources\RelationManagers\RelationManager;
use Filament\Schemas\Schema;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Filament\Tables\Table;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\Rules\Unique;
use Illuminate\Validation\ValidationException;

/**
 * Compensation months for one calendar. Editing changes the draft only; pilots see a month once
 * it is published, and each publication is kept as a numbered revision.
 */
class PeriodsRelationManager extends RelationManager
{
    protected static string $relationship = 'periods';

    protected static ?string $title = 'Payroll months';

    public function form(Schema $schema): Schema
    {
        $calendar = $this->calendar();

        return $schema
            ->components([
                TextInput::make('label')
                    ->label('Month')
                    ->placeholder($calendar->year.'-01')
                    ->required()
                    ->regex('/\A'.$calendar->year.'-(0[1-9]|1[0-2])\z/')
                    ->validationMessages(['regex' => 'Use YYYY-MM within '.$calendar->year.'.'])
                    ->unique(ignoreRecord: true, modifyRuleUsing: fn (Unique $rule): Unique => $rule->where('pay_calendar_id', $calendar->id)),
                Select::make('date_basis')
                    ->options(['UTC' => 'UTC'])
                    ->default('UTC')
                    ->required(),
                DatePicker::make('starts_on')
                    ->label('First day (inclusive)')
                    ->required(),
                DatePicker::make('ends_on')
                    ->label('Last day (inclusive)')
                    ->required()
                    ->afterOrEqual('starts_on'),
            ]);
    }

    public function table(Table $table): Table
    {
        return $table
            ->recordTitleAttribute('label')
            ->modifyQueryUsing(fn ($query) => $query->with('publishedRevision'))
            ->defaultSort('starts_on')
            ->description('Edits are drafts until published. Pilots select the latest published revision; saved audits keep the revision they used.')
            ->columns([
                TextColumn::make('label')->label('Month'),
                TextColumn::make('starts_on')->label('First day')->date('Y-m-d'),
                TextColumn::make('ends_on')->label('Last day')->date('Y-m-d'),
                TextColumn::make('date_basis')->label('Basis'),
                TextColumn::make('status')
                    ->state(fn (CompensationPeriod $record): string => match (true) {
                        $record->publishedRevision === null => 'Not published',
                        $record->hasUnpublishedChanges() => 'Unpublished changes · revision '.$record->publishedRevision->revision.' is live',
                        default => 'Published · revision '.$record->publishedRevision->revision,
                    })
                    ->badge()
                    ->color(fn (CompensationPeriod $record): string => $record->hasUnpublishedChanges() ? 'warning' : 'success'),
                TextColumn::make('coverage')
                    ->label('Coverage')
                    ->state(fn (CompensationPeriod $record): ?string => $this->coverage($record))
                    ->placeholder('—'),
            ])
            ->headerActions([
                CreateAction::make()->label('Add month'),
            ])
            ->recordActions([
                Action::make('publish')
                    ->label('Publish')
                    ->icon(Heroicon::OutlinedCheckBadge)
                    ->visible(fn (CompensationPeriod $record): bool => $record->hasUnpublishedChanges())
                    ->authorize(fn (CompensationPeriod $record): bool => Gate::allows('update', $record))
                    ->modalDescription(fn (CompensationPeriod $record): string => 'Pilots will select '.$record->label.' as '.$record->starts_on->toDateString().' to '.$record->ends_on->toDateString().' ('.$record->date_basis.'). Saved audits keep the revision they used.')
                    ->schema(fn (CompensationPeriod $record): array => [
                        Textarea::make('reason')
                            ->label($record->publishedRevision === null ? 'Note (optional)' : 'Reason for correction')
                            ->required($record->publishedRevision !== null)
                            ->maxLength(500),
                    ])
                    ->action(function (array $data, CompensationPeriod $record, PublishCompensationPeriod $publish, Action $action): void {
                        try {
                            $revision = $publish->handle($this->admin(), $record, $data['reason'] ?? null);
                        } catch (ValidationException $exception) {
                            Notification::make()->danger()->title('Not published')->body((string) collect($exception->errors())->flatten()->first())->send();
                            $action->halt();

                            return;
                        }

                        Notification::make()->success()->title($revision->label.' published as revision '.$revision->revision)->send();
                    }),
                EditAction::make(),
                DeleteAction::make(),
            ]);
    }

    /**
     * A gap or overlap against the neighbouring published months in the same context.
     */
    private function coverage(CompensationPeriod $record): ?string
    {
        $published = $record->publishedRevision;

        if ($published === null) {
            return null;
        }

        $previous = CompensationPeriodRevision::query()->current()
            ->where('context', $published->context)
            ->where('compensation_period_id', '!=', $record->id)
            ->where('starts_on', '<', $published->starts_on->toDateString())
            ->orderByDesc('starts_on')
            ->first();

        if ($previous === null) {
            return null;
        }

        $gap = (int) $previous->ends_on->diffInDays($published->starts_on) - 1;

        return match (true) {
            $gap > 0 => trans_choice('{1} :count-day gap after :label|[2,*] :count-day gap after :label', $gap, ['count' => $gap, 'label' => $previous->label]),
            $gap < 0 => 'Overlaps '.$previous->label,
            default => null,
        };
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
