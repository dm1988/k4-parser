<?php

namespace App\Enums;

enum ScheduleActivityKind: string
{
    case FlightDuty = 'flight_duty';
    case Duty = 'duty';
    case Reserve = 'reserve';
    case Layover = 'layover';
    case Training = 'training';
    case Deadhead = 'deadhead';
    case Off = 'off';
    case OneInSeven = '1in7';

    /** The roster activity code of a 24-hour rest free from duty in seven days. */
    public const string ONE_IN_SEVEN_CODE = '1IN7';

    /**
     * Map a parsed calendar event to the activity it describes.
     *
     * @param  array<string, mixed>  $event
     */
    public static function fromEvent(array $event): self
    {
        return match (ScheduleEventType::fromEvent($event)) {
            ScheduleEventType::Layover => self::Layover,
            ScheduleEventType::Off => self::Off,
            ScheduleEventType::OneInSeven => self::OneInSeven,
            default => match (DutyEventType::fromEvent($event)) {
                DutyEventType::FlightDuty => self::FlightDuty,
                DutyEventType::Deadhead => self::Deadhead,
                DutyEventType::Training => self::Training,
                DutyEventType::ReserveR1, DutyEventType::ReserveR2, DutyEventType::ReserveR4 => self::Reserve,
                DutyEventType::GeneralDuty => self::Duty,
            },
        };
    }

    /**
     * Kinds in the same family describe the same assignment when they overlap. A roster
     * often reports a generic duty period where a bid package reports flight duty.
     */
    public function matchFamily(): string
    {
        return match ($this) {
            self::FlightDuty, self::Duty => 'duty',
            self::OneInSeven => self::Off->value,
            default => $this->value,
        };
    }

    /**
     * Whether the activity is time free from duty rather than something to report for.
     */
    public function isRest(): bool
    {
        return in_array($this, [self::Off, self::OneInSeven, self::Layover], true);
    }

    public function label(): string
    {
        return match ($this) {
            self::FlightDuty => 'Flight duty',
            self::Duty => 'Duty',
            self::Reserve => 'Reserve',
            self::Layover => 'Layover',
            self::Training => 'Training',
            self::Deadhead => 'Deadhead',
            self::Off => 'Off',
            self::OneInSeven => '1-in-7',
        };
    }

    public function calendarType(): string
    {
        return match ($this) {
            self::Layover => ScheduleEventType::Layover->value,
            self::Off => ScheduleEventType::Off->value,
            self::OneInSeven => ScheduleEventType::OneInSeven->value,
            default => ScheduleEventType::Duty->value,
        };
    }

    public function dutyType(): ?string
    {
        return match ($this) {
            self::FlightDuty => DutyEventType::FlightDuty->value,
            self::Deadhead => DutyEventType::Deadhead->value,
            self::Training => DutyEventType::Training->value,
            self::Reserve, self::Duty => DutyEventType::GeneralDuty->value,
            self::Layover, self::Off, self::OneInSeven => null,
        };
    }
}
