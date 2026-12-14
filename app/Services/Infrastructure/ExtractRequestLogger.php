<?php

namespace App\Services\Infrastructure;

use App\Enums\ExtractRequestStatus;
use App\Models\ExtractRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use RuntimeException;
use Throwable;

class ExtractRequestLogger
{
    public function start(
        ?int $userId,
        string $sourceType,
        string $parserType,
        array|UploadedFile|null $file = null,
    ): ExtractRequest {
        $files = $file instanceof UploadedFile ? [$file] : (is_array($file) ? $file : []);
        $paths = array_values(array_filter(array_map(
            static fn (mixed $upload): ?string => $upload instanceof UploadedFile ? $upload->getRealPath() : null,
            $files,
        ), static fn (?string $path): bool => is_string($path) && is_file($path)));
        $hashes = array_map(static fn (string $path): string|false => hash_file('sha256', $path), $paths);
        $sizes = array_map(
            static fn (mixed $upload): int => $upload instanceof UploadedFile ? (int) $upload->getSize() : 0,
            $files,
        );

        return ExtractRequest::create([
            'user_id' => $userId,
            'request_uuid' => (string) Str::uuid(),
            'source_type' => $sourceType,
            'parser_type' => $parserType,
            'status' => ExtractRequestStatus::InProgress->value,
            'extraction_duration_ms' => 0,
            'file_hash' => $hashes === [] ? null : hash('sha256', implode('', $hashes)),
            'file_size_bytes' => $sizes === [] ? null : array_sum($sizes),
            'uploaded_file_count' => count(array_filter(
                $files,
                static fn (mixed $upload): bool => $upload instanceof UploadedFile,
            )),
            'detected_event_count' => 0,
            'detected_flight_count' => 0,
            'detected_hotel_count' => 0,
            'app_version' => config('app.version'),
            'extractor_version' => config('app.extractor_version'),
        ]);
    }

    public function complete(
        ExtractRequest $extractRequest,
        int $startedAt,
        int $detectedEventCount,
        int $detectedFlightCount,
        int $detectedHotelCount,
        ?string $parserType = null,
        ?int $pageCount = null,
        int $failedFileCount = 0,
        ?Throwable $deliveryFailure = null,
    ): void {
        $status = match (true) {
            $deliveryFailure !== null => ExtractRequestStatus::DeliveryFailed,
            $failedFileCount === 0 => ExtractRequestStatus::Success,
            $failedFileCount === $extractRequest->uploaded_file_count => ExtractRequestStatus::Failed,
            default => ExtractRequestStatus::PartialSuccess,
        };

        $updated = $extractRequest->update([
            'parser_type' => $parserType ?? $extractRequest->parser_type,
            'status' => $status->value,
            'error_code' => $deliveryFailure === null ? null : class_basename($deliveryFailure),
            'extraction_duration_ms' => $this->durationMs($startedAt),
            'page_count' => $pageCount,
            'failed_file_count' => $failedFileCount,
            'detected_event_count' => $detectedEventCount,
            'detected_flight_count' => $detectedFlightCount,
            'detected_hotel_count' => $detectedHotelCount,
        ]);

        if (! $updated) {
            throw new RuntimeException('The extraction outcome could not be recorded.');
        }

        if ($deliveryFailure !== null) {
            Log::error('K4 extraction delivery failed', [
                'extract_request_id' => $extractRequest->id,
                'error_code' => $deliveryFailure::class,
            ]);
        }
    }

    public function error(ExtractRequest $extractRequest, int $startedAt, Throwable $e, ?int $failedFileCount = null): void
    {
        $extractRequest->update([
            'status' => ExtractRequestStatus::Failed->value,
            'error_code' => class_basename($e),
            'extraction_duration_ms' => $this->durationMs($startedAt),
            'failed_file_count' => $failedFileCount,
        ]);

        Log::error('K4 extraction failed', [
            'extract_request_id' => $extractRequest->id,
            'error_code' => $e::class,
        ]);
    }

    private function durationMs(int $startedAt): int
    {
        return max(0, (int) round((hrtime(true) - $startedAt) / 1_000_000));
    }
}
