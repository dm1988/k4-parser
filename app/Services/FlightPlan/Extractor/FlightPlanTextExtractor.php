<?php

namespace App\Services\FlightPlan\Extractor;

use App\Exceptions\FlightRouteNotFoundException;
use App\Services\FlightPlan\FlightPlanTextNormalizer;
use Closure;
use Fruitcake\LaravelDebugbar\LaravelDebugbar;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Smalot\PdfParser\Page;
use Smalot\PdfParser\Parser;
use Throwable;

class FlightPlanTextExtractor
{
    public function __construct(
        private readonly Parser $parser,
        private readonly Repository $cache,
        private readonly PdfImagePageTextExtractor $imagePageTextExtractor,
    ) {}

    /** @param  (Closure(string): void)|null  $onProgress */
    public function extract(string $filePath, ?Closure $onProgress = null): string
    {
        $cacheKey = $this->cacheKey($filePath);

        if ($cacheKey === null) {
            return FlightPlanTextNormalizer::normalize($this->read($filePath, $onProgress));
        }

        $readFromPdf = false;
        $text = $this->cache->remember(
            $cacheKey,
            now()->addDays(7),
            function () use ($filePath, $onProgress, &$readFromPdf): string {
                $readFromPdf = true;

                return $this->read($filePath, $onProgress);
            },
        );

        if (! $readFromPdf) {
            $onProgress?->__invoke('Previously extracted text loaded.');
        }

        return FlightPlanTextNormalizer::normalize($text);
    }

    /**
     * Includes the OCR resolution, because the cached text contains OCR output for image-only pages.
     */
    private function cacheKey(string $filePath): ?string
    {
        if (! is_file($filePath)) {
            return null;
        }

        $fileHash = hash_file('sha256', $filePath);

        if ($fileHash === false) {
            return null;
        }

        return 'flight-plan-extractor:v3:pdf-text:r'.$this->imagePageTextExtractor->resolutionDpi().':'.$fileHash;
    }

    /** @param  (Closure(string): void)|null  $onProgress */
    private function read(string $filePath, ?Closure $onProgress): string
    {
        try {
            $onProgress?->__invoke('Reading PDF…');
            $parseStartedAt = microtime(true);

            try {
                $document = $this->parser->parseFile($filePath);
            } finally {
                $this->recordTiming('Flight plan PDF parse', $parseStartedAt, [
                    'operation' => 'parse_file',
                ]);
            }

            $pages = $document->getPages();

            if ($pages === []) {
                $onProgress?->__invoke('Extracting text…');

                return str_replace("\x00", '', $document->getText());
            }

            return $this->readPages($pages, $filePath, $onProgress);
        } catch (FlightRouteNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $throwable) {
            try {
                Log::error('PDF parsing failed', [
                    'error_code' => $throwable::class,
                ]);
            } catch (Throwable) {
                // Logging is best-effort when the Laravel container is unavailable.
            }

            throw FlightRouteNotFoundException::pdfCouldNotBeRead();
        }
    }

    /**
     * @param  array<int, Page>  $pages
     * @param  (Closure(string): void)|null  $onProgress
     */
    private function readPages(array $pages, string $filePath, ?Closure $onProgress): string
    {
        $pageTexts = [];
        $ocrPageIndexes = [];
        $pageCount = count($pages);

        foreach ($pages as $pageIndex => $page) {
            $pageNumber = $pageIndex + 1;
            $pageTextStartedAt = microtime(true);
            $ocrRequired = null;

            if ($pageNumber === 1 || $pageNumber % 10 === 0 || $pageNumber === $pageCount) {
                $onProgress?->__invoke("Extracting text — page {$pageNumber} of {$pageCount}…");
            }

            try {
                $pageText = str_replace("\x00", '', $page->getText());
                $ocrRequired = Str::squish($pageText) === '';
            } finally {
                $this->recordTiming('Flight plan page text extraction', $pageTextStartedAt, [
                    'operation' => 'page_text',
                    'page_index' => $pageIndex,
                    'page_number' => $pageNumber,
                    'ocr_required' => $ocrRequired,
                ]);
            }

            if (! $ocrRequired) {
                $pageTexts[] = trim($pageText);

                continue;
            }

            $ocrPageIndexes[] = $pageIndex;
        }

        $text = implode("\n\n", $pageTexts);

        if ($ocrPageIndexes === []) {
            return $text;
        }

        $ocrPageCount = count($ocrPageIndexes);
        $ocrStartedAt = microtime(true);
        $onProgress?->__invoke('Extracting text from images — '.$ocrPageCount.' '.Str::plural('page', $ocrPageCount).'…');

        try {
            $ocrTexts = $this->imagePageTextExtractor->extractPages($filePath, $ocrPageIndexes);
        } finally {
            $this->recordTiming('Flight plan OCR', $ocrStartedAt, [
                'operation' => 'ocr',
                'page_count' => $ocrPageCount,
            ]);
        }

        foreach ($ocrTexts as $ocrText) {
            if ($ocrText !== '') {
                $text .= "\n".$ocrText;
            }
        }

        return $text;
    }

    /** @param array<string, bool|int|string|null> $context */
    private function recordTiming(string $label, float $startedAt, array $context): void
    {
        try {
            if (! class_exists(LaravelDebugbar::class) || ! app()->bound(LaravelDebugbar::class)) {
                return;
            }

            $debugbar = app(LaravelDebugbar::class);

            if (! $debugbar->isCollecting()) {
                return;
            }

            $debugbar->addMeasure(
                $label,
                $startedAt,
                microtime(true),
                $context,
                'time',
                'Flight plan extraction',
            );
        } catch (Throwable) {
            // Optional diagnostics must not turn successful extraction into a failure.
        }
    }
}
