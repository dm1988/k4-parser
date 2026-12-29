<?php

namespace App\Http\Controllers;

use App\DTOs\ExtractedResultData;
use App\Models\User;
use App\Services\Calendar\ExportPayload;
use App\Services\PilotSchedule\PilotScheduleCalendar;
use App\Services\PilotSchedule\SavedEventCard;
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

    public function duty(Request $request, string $eventId, SavedEventCard $cards): Response
    {
        $user = $this->user($request);
        abort_unless($user->canExportScheduleExtractorDuty(), 403);
        $leg = $user->pilotFlightLegs()->where('public_id', strtolower($eventId))->firstOrFail();
        $duty = $cards->duty($user, $leg);
        abort_if($duty === null, 404);

        return $this->export->exportCalendarEvent(new ExtractedResultData(type: 'pilot_schedule', source: 'timeline', parsed: [
            'calendar_events' => [$duty], 'trip' => ['filename_prefix' => 'k4-duty'],
        ]), $duty['download_id']);
    }

    private function user(Request $request): User
    {
        $user = $request->user();
        abort_unless($user instanceof User, 403);

        return $user;
    }
}
