<?php

namespace App\Http\Controllers;

use App\Models\User;
use App\Services\Calendar\ExportPayload;
use App\Services\PilotSchedule\PilotScheduleCalendar;
use Illuminate\Http\Request;
use Illuminate\Http\Response;

/**
 * Private, authenticated ICS downloads of the signed-in pilot's saved schedule.
 */
class PilotScheduleCalendarController extends Controller
{
    public function __construct(
        private readonly PilotScheduleCalendar $calendar,
        private readonly ExportPayload $export,
    ) {}

    public function index(Request $request): Response
    {
        return $this->export->exportCalendar($this->calendar->forUser($this->user($request)));
    }

    public function event(Request $request, string $eventId): Response
    {
        return $this->export->exportCalendarEvent($this->calendar->forUser($this->user($request)), strtolower($eventId));
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
