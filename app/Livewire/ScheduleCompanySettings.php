<?php

namespace App\Livewire;

use App\Livewire\Concerns\FindsScheduleAssignments;
use App\Services\PilotSchedule\ScheduleEvidence;
use Illuminate\View\View;
use Livewire\Component;

/**
 * The airline's dated duty and rest settings. The Schedule page loads it when it is opened;
 * only an admin can change the settings.
 */
class ScheduleCompanySettings extends Component
{
    use FindsScheduleAssignments;

    /** @var array<string,mixed> */
    public array $company = [];

    public function mount(): void
    {
        $this->authorizedUser();
    }

    public function editPolicy(int $index): void
    {
        $user = $this->authorizedUser();
        abort_unless($user->isAdmin(), 403);
        $this->company = ScheduleEvidence::policies($user)[$index] ?? [];
    }

    public function savePolicy(): void
    {
        $user = $this->authorizedUser();
        abort_unless($user->isAdmin(), 403);
        $validated = $this->validate([
            'company.from' => 'required|date_format:Y-m-d',
            'company.until' => 'nullable|date_format:Y-m-d|after_or_equal:company.from',
            'company.authority' => 'nullable|in:standard,domestic,flag,other',
            'company.cargo' => 'nullable|in:government_contract_cargo,other_cargo',
            'company.government_contract_cargo' => 'nullable|in:yes,no,unknown,inherit',
            'company.other_cargo' => 'nullable|in:yes,no,unknown,inherit',
            'company.agreement' => 'nullable|in:kalitta2021',
            'company.utc' => 'boolean',
        ]);
        ScheduleEvidence::savePolicy($user, $validated['company']);
        $this->dispatch('schedule-policy-saved')->to(PilotSchedule::class);
        session()->flash('company-status', 'Company settings saved for '.ScheduleEvidence::airline($user).'.');
    }

    public function placeholder(): string
    {
        return '<div><p role="status" class="py-2 text-xs">Loading company settings…</p></div>';
    }

    public function render(): View
    {
        $user = $this->authorizedUser();

        return view('livewire.schedule-company-settings', [
            'admin' => $user->isAdmin(),
            'airline' => ScheduleEvidence::airline($user),
            'policies' => ScheduleEvidence::policies($user),
        ]);
    }
}
