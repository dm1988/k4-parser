<?php

namespace App\View\Presenters\FlightRelease;

use App\DTOs\DispatcherNoteData;
use App\DTOs\Maintenance\MaintenanceItemData;
use App\Enums\MaintenanceItemType;
use App\Enums\MaintenanceListingStatus;
use App\View\Models\FlightPlanPageData;
use Illuminate\Support\Number;
use Illuminate\Support\Str;

final readonly class MaintenancePresenter
{
    private const MAINTENANCE_NOTE_PATTERN = '/\b(?:maint(?:enance)?|mx|mel|cdl|dmi|inop(?:erative)?|deferred|defects?)\b/i';

    private const CONVERSION_NOTICE_PATTERN = '/\ADUE TO THE B777-300ERSF CONVERSION, THE FOLLOWING STATUS MESSAGES MAY BE DISPLAYED: '
        .'DETECTOR IFES SMOKE, IFES COOLING FAN, NITROGEN GEN SYS\.? THE FOLLOWING EICAS MESSAGE MAY BE DISPLAYED:? '
        .'PASS OXYGEN LOW\.? ENGINEERING ORDER \(EO\) 25-01 COVERS THESE DIFFERENCES AND MAINTENANCE WRITE UP NOT REQUIRED\.?\z/i';

    private const TIRE_PRESSURE_NOTICE_PATTERN = '/\ATIRE PRESSURE INDICATION SYSTEM DEACTIVATED BY EO 3249-25-01\.? '
        .'THE FOLLOWING STATUS MESSAGES MAY BE DISPLAYED AND A MAINTENAN?CE WRITE UP IS NOT REQUIRED:? TIRE PRESS, TIRE PRESS SYS\.?\z/i';

    private const NOT_PRESENT_CARD_CLASSES = 'border-amber-500/30 border-l-4 border-l-amber-500 bg-amber-500/5 backdrop-blur dark:border-amber-400/30 dark:border-l-amber-400 dark:bg-amber-400/10';

    public function __construct(private ?FlightPlanPageData $pageData) {}

    public function itemStatus(): MaintenanceListingStatus
    {
        return MaintenanceListingStatus::fromSource($this->hasSection(), $this->itemCount());
    }

    public function melCdlStatus(): MaintenanceListingStatus
    {
        return MaintenanceListingStatus::fromSource($this->hasSection(), $this->melCdlItemCount());
    }

    /**
     * Dispatcher notes that mention maintenance, which the release does not list as maintenance items.
     *
     * @return list<string>
     */
    public function relatedNotes(): array
    {
        return array_values(array_map(
            static fn (DispatcherNoteData $note): string => $note->text,
            array_filter(
                $this->pageData?->flightPlan->dispatcherNotes ?? [],
                fn (DispatcherNoteData $note): bool => $this->mentionsMaintenance($note->text),
            ),
        ));
    }

    /**
     * Whether to surface a dispatcher note in the maintenance alert. Routine notices stay in Notes.
     * A labelled entry such as
     * "AIRCRAFT REPETITIVE MAINTENANCE ITEMS: N/A" counts only when it lists something: an empty,
     * N/A, NA, NIL or NONE value means the dispatcher had nothing to report.
     */
    private function mentionsMaintenance(string $text): bool
    {
        if (preg_match(self::MAINTENANCE_NOTE_PATTERN, $text) !== 1) {
            return false;
        }

        $normalized = Str::squish($text);

        if (preg_match(self::CONVERSION_NOTICE_PATTERN, $normalized) === 1
            || preg_match(self::TIRE_PRESSURE_NOTICE_PATTERN, $normalized) === 1) {
            return false;
        }

        $parts = explode(':', $text, 2);

        if (count($parts) === 2 && preg_match(self::MAINTENANCE_NOTE_PATTERN, $parts[1]) !== 1) {
            return preg_match('/^\s*(?:N\/?A|NIL|NONE)?[\s.]*$/i', $parts[1]) !== 1;
        }

        return true;
    }

    public function hasSection(): bool
    {
        return $this->pageData?->flightPlan->maintenanceLog?->sectionPresent === true;
    }

    public function rampFuel(): ?string
    {
        $rampFuel = $this->pageData?->rampFuel();

        return $rampFuel === null ? null : Number::format($rampFuel->amount / 1000, precision: 1);
    }

    public function date(): ?string
    {
        return $this->pageData?->flightPlan->identity->flightDate?->format('m d y');
    }

    public function rampFuelLabel(): string
    {
        $unit = $this->pageData?->rampFuel()?->unit;
        $label = $this->pageData?->userRampFuel === null ? 'Estimated ramp fuel' : 'Ramp fuel, pilot entered';

        return $unit === null
            ? $label
            : $label.' (1,000 '.Str::upper($unit).')';
    }

    public function itemCountLabel(): string
    {
        $count = $this->itemCount();

        return $count.' source-listed '.($count === 1 ? 'item' : 'items');
    }

    public function itemCount(): int
    {
        return count($this->pageData?->flightPlan->maintenanceLog->items ?? []);
    }

    public function counterBadgeColor(): ?string
    {
        return $this->highestPriorityItemType()?->badgeColor();
    }

    public function overviewCardClasses(): ?string
    {
        if ($this->melCdlStatus() === MaintenanceListingStatus::NotPresent) {
            return self::NOT_PRESENT_CARD_CLASSES;
        }

        return $this->highestPriorityItemType()?->overviewCardClasses();
    }

    private function highestPriorityItemType(): ?MaintenanceItemType
    {
        $itemTypes = array_map(
            static fn (MaintenanceItemData $item): MaintenanceItemType => $item->type,
            $this->pageData?->flightPlan->maintenanceLog->items ?? [],
        );

        foreach (MaintenanceItemType::counterPriority() as $type) {
            if (in_array($type, $itemTypes, true)) {
                return $type;
            }
        }

        return null;
    }

    public function melCdlItemCount(): int
    {
        return count(array_filter(
            $this->pageData?->flightPlan->maintenanceLog->items ?? [],
            static fn (MaintenanceItemData $item): bool => in_array(
                $item->type,
                [MaintenanceItemType::Mel, MaintenanceItemType::Cdl],
                true,
            ),
        ));
    }

    public function melCdlItemCountLabel(): string
    {
        $count = $this->melCdlItemCount();

        return $count.' Active MEL/CDL '.($count === 1 ? 'Item' : 'Items');
    }

    public function typeSummary(): ?string
    {
        $counts = [];

        foreach ($this->pageData?->flightPlan->maintenanceLog->items ?? [] as $item) {
            $counts[$item->type->value] = ($counts[$item->type->value] ?? 0) + 1;
        }

        return $this->countSummary($counts);
    }

    public function statusSummary(): ?string
    {
        $counts = [];

        foreach ($this->pageData?->flightPlan->maintenanceLog->items ?? [] as $item) {
            if ($item->status !== null) {
                $counts[$item->status] = ($counts[$item->status] ?? 0) + 1;
            }
        }

        return $this->countSummary($counts);
    }

    /**
     * @return list<array{type: string, typeTitle: string, typeDescription: string, typeBadgeColor: string, number: string, description: string, reference: ?string, status: ?string, limitations: ?string, procedures: ?string, copyable: bool}>
     */
    public function items(): array
    {
        return array_map(static fn (MaintenanceItemData $item): array => [
            'type' => $item->type->value,
            'typeTitle' => $item->type->title(),
            'typeDescription' => $item->type->description(),
            'typeBadgeColor' => $item->type->badgeColor(),
            'number' => $item->number,
            'description' => $item->description,
            'reference' => $item->reference,
            'status' => $item->status,
            'limitations' => $item->limitations,
            'procedures' => $item->procedures,
            'copyable' => in_array($item->type, [MaintenanceItemType::Mel, MaintenanceItemType::Cdl, MaintenanceItemType::Nef], true),
        ], $this->pageData?->flightPlan->maintenanceLog->items ?? []);
    }

    /** @param array<string, int> $counts */
    private function countSummary(array $counts): ?string
    {
        if ($counts === []) {
            return null;
        }

        return implode(' · ', array_map(
            static fn (string $label, int $count): string => $count.' '.Str::upper($label),
            array_keys($counts),
            array_values($counts),
        ));
    }
}
