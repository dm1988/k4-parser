<?php

namespace App\Services\FlightPlan\Extractor;

use App\Enums\PageSegmentationMode;
use App\Exceptions\FlightRouteNotFoundException;
use Illuminate\Contracts\Cache\Repository;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use RuntimeException;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Symfony\Component\Process\Process;
use Throwable;

/**
 * OCRs image-only PDF pages.
 *
 * Pages are rasterized with one pdftoppm call per contiguous page run, and
 * the resulting uncompressed grayscale PGMs are OCRed concurrently (PNG
 * compression was the dominant rendering cost). OCR text is cached by the
 * SHA-256 of the rendered image and the OCR settings, so attachments
 * repeated across releases (e.g. airport AICs) are only OCRed once per setting.
 *
 * Pages render at `services.ocr.resolution_dpi` (200 by default). Raise it to
 * 300 when small text such as registrations, flight numbers or timestamps is
 * misread.
 *
 * Pages recognized with low confidence are retried rotated 180°, because some
 * attachments are scanned upside down; the more confident result wins.
 *
 * Scratch images (~3.5 MB per page) live in the system temp directory rather
 * than storage/, which may be a slow bind mount in development.
 */
class PdfImagePageTextExtractor
{
    private const string CACHE_KEY_PREFIX = 'flight-plan-extractor:ocr-page:v2:';

    private const int DEFAULT_RESOLUTION_DPI = 200;

    private const int MIN_RESOLUTION_DPI = 72;

    private const int MAX_RESOLUTION_DPI = 600;

    private const int RENDER_TIMEOUT_SECONDS_PER_PAGE = 60;

    private const int OCR_TIMEOUT_SECONDS = 30;

    /** Upright readable pages score ~89–95; upside-down pages score ~30–38. */
    private const int UPSIDE_DOWN_CONFIDENCE_THRESHOLD = 60;

    public function __construct(private readonly Repository $cache) {}

    /**
     * The configured rasterization resolution, or the 200 DPI default when the setting is outside 72–600 DPI.
     */
    public function resolutionDpi(): int
    {
        $resolutionDpi = config('services.ocr.resolution_dpi', self::DEFAULT_RESOLUTION_DPI);

        if (! is_int($resolutionDpi) || $resolutionDpi < self::MIN_RESOLUTION_DPI || $resolutionDpi > self::MAX_RESOLUTION_DPI) {
            return self::DEFAULT_RESOLUTION_DPI;
        }

        return $resolutionDpi;
    }

    /**
     * @param  list<int>  $pageIndexes  Zero-based page indexes.
     * @return array<int, string> OCR text keyed by zero-based page index, in ascending page order.
     */
    public function extractPages(
        string $pdfPath,
        array $pageIndexes,
        PageSegmentationMode $pageSegmentationMode = PageSegmentationMode::SingleBlock,
    ): array {
        $tesseract = config('services.ocr.tesseract_path', '/usr/bin/tesseract');
        $pdftoppm = config('services.ocr.pdftoppm_path', '/usr/bin/pdftoppm');

        if (! is_string($tesseract) || ! is_executable($tesseract)
            || ! is_string($pdftoppm) || ! is_executable($pdftoppm)) {
            throw FlightRouteNotFoundException::ocrUnavailable();
        }

        $pageIndexes = array_values(array_unique($pageIndexes));
        sort($pageIndexes);

        if ($pageIndexes === []) {
            return [];
        }

        if ($pageIndexes[0] < 0) {
            throw FlightRouteNotFoundException::ocrFailed();
        }

        $resolutionDpi = $this->resolutionDpi();
        $workingDirectory = $this->makeWorkingDirectory();

        try {
            $imagePaths = $this->renderPages($pdftoppm, $pdfPath, $pageIndexes, $resolutionDpi, $workingDirectory);

            return $this->recognizePages($tesseract, $imagePaths, $resolutionDpi, $pageSegmentationMode);
        } catch (FlightRouteNotFoundException $exception) {
            throw $exception;
        } catch (Throwable $throwable) {
            $this->logFailure('ocr', $pageIndexes[0], $throwable);

            throw FlightRouteNotFoundException::ocrFailed();
        } finally {
            File::deleteDirectory($workingDirectory);
        }
    }

    /**
     * @param  list<int>  $pageIndexes
     * @return array<int, string> Image paths keyed by page index.
     */
    private function renderPages(string $pdftoppm, string $pdfPath, array $pageIndexes, int $resolutionDpi, string $workingDirectory): array
    {
        $processes = [];

        foreach ($this->contiguousRuns($pageIndexes) as [$firstPageIndex, $lastPageIndex]) {
            $process = new Process([
                $pdftoppm,
                '-f',
                (string) ($firstPageIndex + 1),
                '-l',
                (string) ($lastPageIndex + 1),
                '-r',
                (string) $resolutionDpi,
                '-gray',
                $pdfPath,
                $workingDirectory.'/page',
            ]);
            $process->setTimeout(self::RENDER_TIMEOUT_SECONDS_PER_PAGE * ($lastPageIndex - $firstPageIndex + 1));
            $processes[$firstPageIndex] = $process;
        }

        $this->runConcurrently('rasterization', $processes);

        $imagePaths = [];

        foreach (glob($workingDirectory.'/page-*.pgm') ?: [] as $imagePath) {
            if (preg_match('/-(\d+)\.pgm$/', $imagePath, $matches) === 1) {
                $imagePaths[(int) $matches[1] - 1] = $imagePath;
            }
        }

        foreach ($pageIndexes as $pageIndex) {
            if (! isset($imagePaths[$pageIndex])) {
                $this->logFailure('rasterization', $pageIndex, null);

                throw FlightRouteNotFoundException::ocrFailed();
            }
        }

        $imagePaths = array_intersect_key($imagePaths, array_flip($pageIndexes));
        ksort($imagePaths);

        return $imagePaths;
    }

    /**
     * @param  array<int, string>  $imagePaths  Image paths keyed by page index.
     * @return array<int, string>
     */
    private function recognizePages(string $tesseract, array $imagePaths, int $resolutionDpi, PageSegmentationMode $pageSegmentationMode): array
    {
        $cacheKeyPrefix = self::CACHE_KEY_PREFIX.'r'.$resolutionDpi.'-gray-psm'.$pageSegmentationMode->value.':';

        /** @var array<int, string> $cacheKeys */
        $cacheKeys = [];
        /** @var array<string, string> $textsByCacheKey */
        $textsByCacheKey = [];
        /** @var array<string, true> $queuedCacheKeys */
        $queuedCacheKeys = [];
        /** @var array<int, Process> $processes */
        $processes = [];

        foreach ($imagePaths as $pageIndex => $imagePath) {
            $cacheKey = $cacheKeyPrefix.hash_file('sha256', $imagePath);
            $cacheKeys[$pageIndex] = $cacheKey;

            if (isset($textsByCacheKey[$cacheKey]) || isset($queuedCacheKeys[$cacheKey])) {
                continue;
            }

            $cachedText = $this->cache->get($cacheKey);

            if (is_string($cachedText)) {
                $textsByCacheKey[$cacheKey] = $cachedText;

                continue;
            }

            $processes[$pageIndex] = $this->ocrProcess($tesseract, $imagePath, $pageSegmentationMode);
            $queuedCacheKeys[$cacheKey] = true;
        }

        $this->runConcurrently('ocr', $processes);

        /** @var array<int, array{text: string, confidence: float|null}> $recognitions */
        $recognitions = [];
        /** @var array<int, Process> $halfTurnProcesses */
        $halfTurnProcesses = [];

        foreach (array_keys($processes) as $pageIndex) {
            $recognitions[$pageIndex] = $this->readRecognition($imagePaths[$pageIndex]);
            $confidence = $recognitions[$pageIndex]['confidence'];

            if ($confidence === null || $confidence >= self::UPSIDE_DOWN_CONFIDENCE_THRESHOLD) {
                continue;
            }

            $rotatedImagePath = $this->rotateHalfTurn($imagePaths[$pageIndex]);

            if ($rotatedImagePath !== null) {
                $halfTurnProcesses[$pageIndex] = $this->ocrProcess($tesseract, $rotatedImagePath, $pageSegmentationMode);
            }
        }

        $this->runConcurrently('ocr', $halfTurnProcesses);

        foreach (array_keys($halfTurnProcesses) as $pageIndex) {
            $rotated = $this->readRecognition($this->halfTurnPath($imagePaths[$pageIndex]));

            if ($rotated['confidence'] !== null && $rotated['confidence'] > $recognitions[$pageIndex]['confidence']) {
                $recognitions[$pageIndex] = $rotated;
            }
        }

        foreach ($recognitions as $pageIndex => $recognition) {
            $textsByCacheKey[$cacheKeys[$pageIndex]] = $recognition['text'];
            $this->cache->put($cacheKeys[$pageIndex], $recognition['text'], now()->addDays(30));
        }

        $texts = [];

        foreach ($cacheKeys as $pageIndex => $cacheKey) {
            $texts[$pageIndex] = $textsByCacheKey[$cacheKey];
        }

        return $texts;
    }

    /**
     * Writes `{image}.txt` and `{image}.tsv` (per-word confidence) in a single recognition pass.
     */
    private function ocrProcess(string $tesseract, string $imagePath, PageSegmentationMode $pageSegmentationMode): Process
    {
        $process = new Process([$tesseract, $imagePath, $this->outputBase($imagePath), '--psm', (string) $pageSegmentationMode->value, 'txt', 'tsv']);
        $process->setEnv(['OMP_THREAD_LIMIT' => '1']);
        $process->setTimeout(self::OCR_TIMEOUT_SECONDS);

        return $process;
    }

    /**
     * @return array{text: string, confidence: float|null} Mean word confidence (0–100), or null when no words were found.
     */
    private function readRecognition(string $imagePath): array
    {
        $outputBase = $this->outputBase($imagePath);
        $text = file_get_contents($outputBase.'.txt');
        $rows = file($outputBase.'.tsv', FILE_IGNORE_NEW_LINES);

        if ($text === false || $rows === false) {
            throw new RuntimeException('Tesseract did not write its output files.');
        }

        $confidences = [];

        foreach (array_slice($rows, 1) as $row) {
            $columns = explode("\t", $row);

            if (count($columns) >= 12 && trim($columns[11]) !== '' && (float) $columns[10] >= 0) {
                $confidences[] = (float) $columns[10];
            }
        }

        return [
            'text' => trim($text),
            'confidence' => $confidences === [] ? null : array_sum($confidences) / count($confidences),
        ];
    }

    /**
     * Writes a copy of a binary 8-bit PGM rotated by 180°, which is the pixel data reversed.
     *
     * @return string|null The rotated image path, or null when the image is not an 8-bit binary PGM.
     */
    private function rotateHalfTurn(string $imagePath): ?string
    {
        $image = file_get_contents($imagePath);

        if ($image === false || preg_match('/\AP5\s+\d+\s+\d+\s+(\d+)\s/', $image, $matches) !== 1 || (int) $matches[1] > 255) {
            return null;
        }

        $header = $matches[0];
        $rotatedImagePath = $this->halfTurnPath($imagePath);
        file_put_contents($rotatedImagePath, $header.strrev(substr($image, strlen($header))));

        return $rotatedImagePath;
    }

    private function halfTurnPath(string $imagePath): string
    {
        return $this->outputBase($imagePath).'-rotated-180.pgm';
    }

    private function outputBase(string $imagePath): string
    {
        return preg_replace('/\.pgm\z/', '', $imagePath) ?? $imagePath;
    }

    /**
     * Runs processes with at most `services.ocr.max_processes` alive at once.
     * Stops the remaining processes and throws on the first failure.
     *
     * @param  'rasterization'|'ocr'  $stage
     * @param  array<int, Process>  $processes  Keyed by the page index used in failure logs.
     */
    private function runConcurrently(string $stage, array $processes): void
    {
        if ($processes === []) {
            return;
        }

        $maxProcesses = max(1, (int) config('services.ocr.max_processes', 2));
        $pending = $processes;
        $running = [];
        $currentPageIndex = array_key_first($processes);

        try {
            while ($pending !== [] || $running !== []) {
                while ($pending !== [] && count($running) < $maxProcesses) {
                    $currentPageIndex = array_key_first($pending);
                    $running[$currentPageIndex] = $pending[$currentPageIndex];
                    unset($pending[$currentPageIndex]);
                    $running[$currentPageIndex]->start();
                }

                foreach ($running as $pageIndex => $process) {
                    $currentPageIndex = $pageIndex;
                    $process->checkTimeout();

                    if ($process->isRunning()) {
                        continue;
                    }

                    unset($running[$pageIndex]);

                    if (! $process->isSuccessful()) {
                        throw new ProcessFailedException($process);
                    }
                }

                if ($running !== []) {
                    usleep(10_000);
                }
            }
        } catch (Throwable $throwable) {
            foreach ($running as $process) {
                $process->stop(0);
            }

            $this->logFailure($stage, $currentPageIndex, $throwable);

            throw FlightRouteNotFoundException::ocrFailed();
        }
    }

    /**
     * @param  list<int>  $sortedPageIndexes
     * @return list<array{0: int, 1: int}> Inclusive [first, last] page index pairs.
     */
    private function contiguousRuns(array $sortedPageIndexes): array
    {
        $runs = [];

        foreach ($sortedPageIndexes as $pageIndex) {
            $lastRun = array_key_last($runs);

            if ($lastRun !== null && $runs[$lastRun][1] === $pageIndex - 1) {
                $runs[$lastRun][1] = $pageIndex;

                continue;
            }

            $runs[] = [$pageIndex, $pageIndex];
        }

        return $runs;
    }

    private function makeWorkingDirectory(): string
    {
        $temporaryFile = tempnam(sys_get_temp_dir(), 'flight-plan-ocr-');

        if ($temporaryFile === false) {
            throw FlightRouteNotFoundException::ocrFailed();
        }

        $workingDirectory = $temporaryFile.'.d';

        try {
            if (! mkdir($workingDirectory, 0700)) {
                throw FlightRouteNotFoundException::ocrFailed();
            }
        } finally {
            File::delete($temporaryFile);
        }

        return $workingDirectory;
    }

    private function logFailure(string $stage, int $pageIndex, ?Throwable $throwable): void
    {
        Log::error('Flight plan image page extraction failed', [
            'stage' => $stage,
            'page_number' => $pageIndex + 1,
            'error_code' => $throwable === null ? null : $throwable::class,
            'exit_code' => $throwable instanceof ProcessFailedException
                ? $throwable->getProcess()->getExitCode()
                : null,
        ]);
    }
}
