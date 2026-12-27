<?php

namespace App\Http\Resources\Api\V1;

use App\Enums\ScheduleExtractionError;
use App\Enums\ScheduleExtractionStatus;
use App\Models\ScheduleExtraction;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

/** @mixin ScheduleExtraction */
class ScheduleExtractionResource extends JsonResource
{
    /**
     * URLs are paths on the API origin, so they stay correct behind a TLS-terminating proxy.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        $completed = $this->status === ScheduleExtractionStatus::Completed;

        return [
            'id' => $this->uuid,
            'status' => $this->status->value,
            'status_url' => route('api.v1.schedule-extractions.show', ['uuid' => $this->uuid], absolute: false),
            'expires_at' => $this->expires_at->toIso8601ZuluString(),
            'event_count' => $this->when($completed, fn (): ?int => $this->event_count),
            'events_url' => $this->when($completed, fn (): string => route('api.v1.schedule-extractions.events', ['uuid' => $this->uuid], absolute: false)),
            'error' => $this->when($this->status === ScheduleExtractionStatus::Failed, function (): array {
                $error = $this->error_code ?? ScheduleExtractionError::ProcessingFailed;

                return [
                    'code' => $error->value,
                    'message' => $error->message($this->error_file_position),
                    'file_position' => $this->error_file_position,
                ];
            }),
        ];
    }
}
