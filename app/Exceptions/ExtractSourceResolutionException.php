<?php

namespace App\Exceptions;

use App\Enums\ScheduleExtractionError;
use RuntimeException;
use Throwable;

class ExtractSourceResolutionException extends RuntimeException
{
    /**
     * @param  array<string, string|list<string>>  $errors
     */
    public function __construct(
        string $message,
        private readonly array $errors,
        ?Throwable $previous = null,
        public readonly ?int $failedFileCount = null,
        public readonly ?ScheduleExtractionError $reason = null,
        public readonly ?int $filePosition = null,
    ) {
        parent::__construct($message, previous: $previous);
    }

    /**
     * @return array<string, string|list<string>>
     */
    public function errors(): array
    {
        return $this->errors;
    }

    public static function fromThrowable(Throwable $throwable, bool $hasFile): self
    {
        if ($hasFile) {
            return self::forFile('The uploaded schedule could not be processed. Try uploading it again or paste the schedule text.', $throwable);
        }

        $message = 'The pasted schedule could not be read. Try pasting it again or upload the schedule.';

        return new self($message, ['file' => $message], $throwable);
    }

    public static function forFile(string $message, ?Throwable $previous = null, ?ScheduleExtractionError $reason = null): self
    {
        return new self($message, ['file' => $message], $previous, reason: $reason);
    }
}
