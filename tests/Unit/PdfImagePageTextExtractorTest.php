<?php

namespace Tests\Unit;

use App\Enums\PageSegmentationMode;
use App\Exceptions\FlightRouteNotFoundException;
use App\Services\FlightPlan\Extractor\PdfImagePageTextExtractor;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Support\Facades\Log;
use Symfony\Component\Process\Exception\ProcessFailedException;
use Tests\TestCase;

class PdfImagePageTextExtractorTest extends TestCase
{
    /** @var list<string> */
    private array $temporaryPaths = [];

    protected function tearDown(): void
    {
        foreach ($this->temporaryPaths as $path) {
            @unlink($path);
        }

        parent::tearDown();
    }

    public function test_it_renders_each_contiguous_page_run_once_and_returns_text_keyed_by_page_index(): void
    {
        $argumentLog = $this->temporaryFile();
        config()->set('services.ocr.pdftoppm_path', $this->pdftoppm(
            'printf "%s\n" "$*" >> '.escapeshellarg($argumentLog),
            'printf "  PAGE %s  \n" "$i"',
        ));
        config()->set('services.ocr.tesseract_path', $this->tesseract('text=$(cat "$1")'));
        $before = $this->ocrTemporaryFiles();

        $texts = $this->extractor()->extractPages('/tmp/release.pdf', [4, 1, 2]);

        $this->assertSame([1 => 'PAGE 2', 2 => 'PAGE 3', 4 => 'PAGE 5'], $texts);
        $calls = file($argumentLog, FILE_IGNORE_NEW_LINES);
        $this->assertIsArray($calls);
        sort($calls);
        $this->assertCount(2, $calls);
        $this->assertStringStartsWith('-f 2 -l 3 -r 200 -gray /tmp/release.pdf ', $calls[0]);
        $this->assertStringStartsWith('-f 5 -l 5 -r 200 -gray /tmp/release.pdf ', $calls[1]);
        $this->assertSame($before, $this->ocrTemporaryFiles());
    }

    public function test_identical_rendered_pages_are_ocred_once_and_reused_across_documents(): void
    {
        $ocrRunLog = $this->temporaryFile();
        config()->set('services.ocr.pdftoppm_path', $this->pdftoppm('', 'printf "P5\n2 1\n255\nAB"'));
        config()->set('services.ocr.tesseract_path', $this->tesseract(
            'printf run >> '.escapeshellarg($ocrRunLog).'; text="HONG KONG AIC"',
        ));
        $extractor = $this->extractor();

        $firstRelease = $extractor->extractPages('/tmp/first-release.pdf', [0, 1]);
        $secondRelease = $extractor->extractPages('/tmp/second-release.pdf', [7]);

        $this->assertSame([0 => 'HONG KONG AIC', 1 => 'HONG KONG AIC'], $firstRelease);
        $this->assertSame([7 => 'HONG KONG AIC'], $secondRelease);
        $this->assertSame('run', file_get_contents($ocrRunLog));
    }

    public function test_pages_render_at_the_configured_resolution_and_ocr_text_is_cached_per_resolution(): void
    {
        $argumentLog = $this->temporaryFile();
        $ocrRunLog = $this->temporaryFile();
        config()->set('services.ocr.pdftoppm_path', $this->pdftoppm(
            'printf "%s\n" "$*" >> '.escapeshellarg($argumentLog),
            'printf "P5\n2 1\n255\nAB"',
        ));
        config()->set('services.ocr.tesseract_path', $this->tesseract(
            'printf run >> '.escapeshellarg($ocrRunLog).'; text="N705CK"',
        ));
        $extractor = $this->extractor();

        $atDefaultResolution = $extractor->extractPages('/tmp/release.pdf', [0]);
        config()->set('services.ocr.resolution_dpi', 300);
        $atHighResolution = $extractor->extractPages('/tmp/release.pdf', [0]);
        $atHighResolutionAgain = $extractor->extractPages('/tmp/release.pdf', [0]);

        $this->assertSame([0 => 'N705CK'], $atDefaultResolution);
        $this->assertSame([0 => 'N705CK'], $atHighResolution);
        $this->assertSame([0 => 'N705CK'], $atHighResolutionAgain);
        $calls = file($argumentLog, FILE_IGNORE_NEW_LINES);
        $this->assertIsArray($calls);
        $this->assertStringStartsWith('-f 1 -l 1 -r 200 -gray /tmp/release.pdf ', $calls[0]);
        $this->assertStringStartsWith('-f 1 -l 1 -r 300 -gray /tmp/release.pdf ', $calls[1]);
        $this->assertSame('runrun', file_get_contents($ocrRunLog));
    }

    public function test_the_page_segmentation_mode_is_set_per_call_and_ocr_text_is_cached_per_mode(): void
    {
        config()->set('services.ocr.pdftoppm_path', $this->pdftoppm('', 'printf "P5\n2 1\n255\nAB"'));
        config()->set('services.ocr.tesseract_path', $this->tesseract('text="PSM $4"'));
        $extractor = $this->extractor();

        $byDefault = $extractor->extractPages('/tmp/release.pdf', [0]);
        $automatic = $extractor->extractPages('/tmp/release.pdf', [0], PageSegmentationMode::Automatic);

        $this->assertSame([0 => 'PSM 6'], $byDefault);
        $this->assertSame([0 => 'PSM 3'], $automatic);
    }

    public function test_the_rotated_retry_uses_the_requested_page_segmentation_mode(): void
    {
        config()->set('services.ocr.pdftoppm_path', $this->pdftoppm('', 'printf "P5\n2 1\n255\nAB"'));
        config()->set('services.ocr.tesseract_path', $this->tesseract(
            'case "$1" in *-rotated-180.pgm) text="ROTATED PSM $4"; confidence=95;; *) text=upright; confidence=30;; esac',
        ));

        $texts = $this->extractor()->extractPages('/tmp/release.pdf', [0], PageSegmentationMode::SingleColumn);

        $this->assertSame([0 => 'ROTATED PSM 4'], $texts);
    }

    public function test_an_out_of_range_resolution_falls_back_to_200_dpi(): void
    {
        $argumentLog = $this->temporaryFile();
        config()->set('services.ocr.pdftoppm_path', $this->pdftoppm(
            'printf "%s\n" "$*" >> '.escapeshellarg($argumentLog),
            'printf pgm',
        ));
        config()->set('services.ocr.tesseract_path', $this->tesseract('text=$(cat "$1")'));
        config()->set('services.ocr.resolution_dpi', 0);

        $this->extractor()->extractPages('/tmp/release.pdf', [0]);

        $this->assertStringStartsWith('-f 1 -l 1 -r 200 -gray /tmp/release.pdf ', (string) file_get_contents($argumentLog));
    }

    public function test_upside_down_pages_are_recognized_after_a_half_turn(): void
    {
        config()->set('services.ocr.pdftoppm_path', $this->pdftoppm('', 'printf "P5\n2 1\n255\nAB"'));
        config()->set('services.ocr.tesseract_path', $this->tesseract(
            'case "$(tail -c 2 "$1")" in BA) text="PAGE 2 OF 2"; confidence=94;; *) text="Z JO Z OBVd"; confidence=31;; esac',
        ));

        $texts = $this->extractor()->extractPages('/tmp/release.pdf', [0]);

        $this->assertSame([0 => 'PAGE 2 OF 2'], $texts);
    }

    public function test_low_confidence_pages_keep_upright_text_when_a_half_turn_is_not_more_confident(): void
    {
        config()->set('services.ocr.pdftoppm_path', $this->pdftoppm('', 'printf "P5\n2 1\n255\nAB"'));
        config()->set('services.ocr.tesseract_path', $this->tesseract(
            'case "$(tail -c 2 "$1")" in BA) text="SIHT"; confidence=20;; *) text="FAINT SCAN"; confidence=45;; esac',
        ));

        $texts = $this->extractor()->extractPages('/tmp/release.pdf', [0]);

        $this->assertSame([0 => 'FAINT SCAN'], $texts);
    }

    public function test_failed_ocr_is_logged_and_not_cached(): void
    {
        $log = Log::spy();
        config()->set('services.ocr.pdftoppm_path', $this->pdftoppm('', 'printf "FLIGHT PLAN"'));
        config()->set('services.ocr.tesseract_path', $this->executable(
            'printf "PRIVATE RELEASE CONTENT" >&2'."\n".
            'exit 3',
        ));
        $extractor = $this->extractor();

        try {
            $extractor->extractPages('/tmp/release.pdf', [1]);
            $this->fail('Expected OCR failure was not thrown.');
        } catch (FlightRouteNotFoundException $exception) {
            $this->assertSame('An image-only page in the uploaded PDF could not be read by OCR.', $exception->getMessage());
        }

        $log->shouldHaveReceived('error')->once()->with('Flight plan image page extraction failed', [
            'stage' => 'ocr',
            'page_number' => 2,
            'error_code' => ProcessFailedException::class,
            'exit_code' => 3,
        ]);
        config()->set('services.ocr.tesseract_path', $this->tesseract('text=$(cat "$1")'));
        $this->assertSame([1 => 'FLIGHT PLAN'], $extractor->extractPages('/tmp/release.pdf', [1]));
    }

    public function test_it_reports_missing_poppler_as_unavailable(): void
    {
        config()->set('services.ocr.pdftoppm_path', '/missing/pdftoppm');

        $this->expectException(FlightRouteNotFoundException::class);
        $this->expectExceptionMessage('OCR is unavailable');

        $this->extractor()->extractPages('/tmp/release.pdf', [0]);
    }

    public function test_ocr_uses_one_thread_without_changing_the_parent_process_environment(): void
    {
        config()->set('services.ocr.pdftoppm_path', $this->pdftoppm('', 'printf pgm'));
        config()->set('services.ocr.tesseract_path', $this->tesseract('text=$OMP_THREAD_LIMIT'));
        $previousLimit = getenv('OMP_THREAD_LIMIT');
        putenv('OMP_THREAD_LIMIT=8');

        try {
            $this->assertSame([0 => '1'], $this->extractor()->extractPages('/tmp/release.pdf', [0]));
            $this->assertSame('8', getenv('OMP_THREAD_LIMIT'));
        } finally {
            putenv($previousLimit === false ? 'OMP_THREAD_LIMIT' : 'OMP_THREAD_LIMIT='.$previousLimit);
        }
    }

    public function test_it_rejects_negative_page_indexes(): void
    {
        config()->set('services.ocr.pdftoppm_path', $this->executable('exit 0'));
        config()->set('services.ocr.tesseract_path', $this->executable('exit 0'));

        $this->expectException(FlightRouteNotFoundException::class);
        $this->expectExceptionMessage('could not be read by OCR');

        $this->extractor()->extractPages('/tmp/release.pdf', [-1, 0]);
    }

    public function test_it_cleans_up_partial_images_after_rendering_fails(): void
    {
        $log = Log::spy();
        config()->set('services.ocr.pdftoppm_path', $this->pdftoppm(
            '',
            'printf partial',
            'printf "PRIVATE RELEASE CONTENT /private/release.pdf" >&2'."\n".'exit 2',
        ));
        config()->set('services.ocr.tesseract_path', $this->executable('exit 0'));
        $before = $this->ocrTemporaryFiles();

        try {
            $this->extractor()->extractPages('/tmp/release.pdf', [0]);
            $this->fail('Expected OCR failure was not thrown.');
        } catch (FlightRouteNotFoundException $exception) {
            $this->assertSame('An image-only page in the uploaded PDF could not be read by OCR.', $exception->getMessage());
        }

        $this->assertSame($before, $this->ocrTemporaryFiles());
        $log->shouldHaveReceived('error')->once()->with('Flight plan image page extraction failed', [
            'stage' => 'rasterization',
            'page_number' => 1,
            'error_code' => ProcessFailedException::class,
            'exit_code' => 2,
        ]);
    }

    public function test_it_fails_when_poppler_does_not_write_an_image_for_a_requested_page(): void
    {
        config()->set('services.ocr.pdftoppm_path', $this->executable('exit 0'));
        config()->set('services.ocr.tesseract_path', $this->executable('exit 0'));
        $before = $this->ocrTemporaryFiles();

        try {
            $this->extractor()->extractPages('/tmp/release.pdf', [0]);
            $this->fail('Expected OCR failure was not thrown.');
        } catch (FlightRouteNotFoundException $exception) {
            $this->assertSame('An image-only page in the uploaded PDF could not be read by OCR.', $exception->getMessage());
        }

        $this->assertSame($before, $this->ocrTemporaryFiles());
    }

    private function extractor(): PdfImagePageTextExtractor
    {
        return new PdfImagePageTextExtractor(new Repository(new ArrayStore));
    }

    /**
     * Builds a fake pdftoppm that writes one `{prefix}-{page}.pgm` per page in the `-f`/`-l` range.
     *
     * @param  string  $beforeRender  Shell commands run with the original arguments.
     * @param  string  $writePage  Shell command whose stdout becomes the image for page `$i`.
     */
    private function pdftoppm(string $beforeRender, string $writePage, string $afterRender = ''): string
    {
        return $this->executable(
            $beforeRender."\n".
            'while [ $# -gt 0 ]; do case "$1" in -f) first=$2; shift 2;; -l) last=$2; shift 2;; *) output=$1; shift;; esac; done'."\n".
            'i=$first; while [ "$i" -le "$last" ]; do '.$writePage.' > "$output-$i.pgm"; i=$((i+1)); done'."\n".
            $afterRender,
        );
    }

    /**
     * Builds a fake tesseract that writes `{base}.txt` and a one-word `{base}.tsv`, like `tesseract <image> <base> --psm <mode> txt tsv`.
     *
     * @param  string  $recognize  Shell commands that set `$text` from the original arguments (`$4` is the mode) and, optionally, `$confidence` (defaults to 95).
     */
    private function tesseract(string $recognize): string
    {
        return $this->executable(
            '[ -f "$1" ] && [ "$3" = --psm ] && [ "$5" = txt ] && [ "$6" = tsv ] || exit 1'."\n".
            $recognize."\n".
            'printf "%s" "$text" > "$2.txt"'."\n".
            'printf "level\tpage_num\tblock_num\tpar_num\tline_num\tword_num\tleft\ttop\twidth\theight\tconf\ttext\n" > "$2.tsv"'."\n".
            'printf "5\t1\t1\t1\t1\t1\t0\t0\t1\t1\t%s\tword\n" "${confidence:-95}" >> "$2.tsv"',
        );
    }

    private function temporaryFile(): string
    {
        $path = tempnam(sys_get_temp_dir(), 'ocr-test-');
        $this->assertIsString($path);
        $this->temporaryPaths[] = $path;

        return $path;
    }

    private function executable(string $commands): string
    {
        $path = $this->temporaryFile();
        file_put_contents($path, "#!/bin/sh\n{$commands}\n");
        chmod($path, 0700);

        return $path;
    }

    /** @return list<string> */
    private function ocrTemporaryFiles(): array
    {
        return glob(sys_get_temp_dir().'/flight-plan-ocr-*') ?: [];
    }
}
