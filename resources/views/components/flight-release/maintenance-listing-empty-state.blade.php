@props(['status'])

@if ($status === \App\Enums\MaintenanceListingStatus::NotPresent)
    <x-flight-release.empty-state
        {{ $attributes }}
        title="Maintenance section not present in this release"
        message="MEL, CDL, NEF, and DMI status is unknown. No value or status has been inferred."
        icon="document-magnifying-glass"
    />
@elseif ($status === \App\Enums\MaintenanceListingStatus::NoneListed)
    <x-flight-release.empty-state
        {{ $attributes }}
        title="None listed"
        message="The maintenance section is present and lists no MEL, CDL, NEF, or DMI items."
        icon="clipboard-document-check"
    />
@endif
