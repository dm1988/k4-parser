<?php

namespace Tests\Unit;

use App\Enums\ReleaseStatus;
use App\Exceptions\FlightRouteNotFoundException;
use App\Services\FlightPlan\Extractor\Etops\EtopsRouteExtractor;
use App\Services\FlightPlan\Extractor\FlightPlanTextExtractor;
use App\Services\FlightPlan\Extractor\GeneralDeclarationExtractor;
use App\Services\FlightPlan\Extractor\PdfImagePageTextExtractor;
use App\Services\FlightPlan\Extractor\ReleaseStatusExtractor;
use Fruitcake\LaravelDebugbar\LaravelDebugbar;
use Illuminate\Cache\ArrayStore;
use Illuminate\Cache\Repository;
use Illuminate\Support\Facades\Log;
use Mockery\MockInterface;
use Mockery\VerificationDirector;
use Smalot\PdfParser\Document;
use Smalot\PdfParser\Page;
use Smalot\PdfParser\Parser;
use Tests\TestCase;

class FlightPlanTextExtractorTest extends TestCase
{
    public function test_page_labels_are_removed_from_native_ocr_and_cached_text(): void
    {
        $path = tempnam('/tmp', 'flight-plan-headers-');
        $this->assertIsString($path);
        file_put_contents($path, 'pdf bytes');
        $nativePage = $this->createMock(Page::class);
        $nativePage->expects($this->once())->method('getText')->willReturn('NATIVE KALITTA BRIEF PAGE 1 OF 2 PAGE 1 OF 2');
        $imagePage = $this->createMock(Page::class);
        $imagePage->expects($this->once())->method('getText')->willReturn('');
        $document = $this->createMock(Document::class);
        $document->expects($this->once())->method('getPages')->willReturn([$nativePage, $imagePage]);
        $parser = $this->createMock(Parser::class);
        $parser->expects($this->once())->method('parseFile')->with($path)->willReturn($document);
        $ocr = $this->createMock(PdfImagePageTextExtractor::class);
        $ocr->expects($this->once())->method('extractPages')->with($path, [1])->willReturn([1 => "OCR\x00 PAGE 2 OF 2"]);
        $extractor = new FlightPlanTextExtractor($parser, new Repository(new ArrayStore), $ocr);

        try {
            $text = $extractor->extract($path);

            $this->assertSame("NATIVE \f \f\nOCR \f", $text);
            $this->assertSame($text, $extractor->extract($path));
        } finally {
            unlink($path);
        }
    }

    public function test_existing_cached_text_is_cleaned_without_rereading_the_pdf(): void
    {
        $path = tempnam('/tmp', 'cached-flight-plan-headers-');
        $this->assertIsString($path);
        file_put_contents($path, 'cached pdf bytes');
        $cache = new Repository(new ArrayStore);
        $cache->put('flight-plan-extractor:v3:pdf-text:r200:'.hash_file('sha256', $path), 'CACHED KALITTA BRIEF PAGE 1 OF 1');
        $parser = $this->createMock(Parser::class);
        $parser->expects($this->never())->method('parseFile');
        $extractor = new FlightPlanTextExtractor($parser, $cache, app(PdfImagePageTextExtractor::class));

        try {
            $this->assertSame("CACHED \f", $extractor->extract($path));
        } finally {
            unlink($path);
        }
    }

    public function test_text_cached_at_another_ocr_resolution_is_read_again(): void
    {
        $path = tempnam('/tmp', 'flight-plan-resolution-');
        $this->assertIsString($path);
        file_put_contents($path, 'pdf bytes');
        $cache = new Repository(new ArrayStore);
        $cache->put('flight-plan-extractor:v3:pdf-text:r200:'.hash_file('sha256', $path), 'TEXT READ AT 200 DPI');
        config()->set('services.ocr.resolution_dpi', 300);
        $document = $this->createMock(Document::class);
        $document->expects($this->once())->method('getPages')->willReturn([]);
        $document->expects($this->once())->method('getText')->willReturn('TEXT READ AT 300 DPI');
        $parser = $this->createMock(Parser::class);
        $parser->expects($this->once())->method('parseFile')->with($path)->willReturn($document);
        $extractor = new FlightPlanTextExtractor($parser, $cache, app(PdfImagePageTextExtractor::class));

        try {
            $this->assertSame('TEXT READ AT 300 DPI', $extractor->extract($path));
            $this->assertSame('TEXT READ AT 300 DPI', $cache->get('flight-plan-extractor:v3:pdf-text:r300:'.hash_file('sha256', $path)));
        } finally {
            unlink($path);
        }
    }

    public function test_page_cleanup_also_covers_document_text_without_pages_or_a_cache_key(): void
    {
        $document = $this->createMock(Document::class);
        $document->expects($this->once())->method('getPages')->willReturn([]);
        $document->expects($this->once())->method('getText')->willReturn('BEFORE KALITTA BRIEF PAGE 1 OF 1 AFTER');
        $parser = $this->createMock(Parser::class);
        $parser->expects($this->once())->method('parseFile')->willReturn($document);
        $extractor = new FlightPlanTextExtractor($parser, new Repository(new ArrayStore), app(PdfImagePageTextExtractor::class));

        $this->assertSame("BEFORE \f AFTER", $extractor->extract('/tmp/missing-flight-plan-header-test.pdf'));
    }

    public function test_preliminary_status_is_detected_when_page_one_ocr_is_appended_after_native_pages_and_when_text_is_cached(): void
    {
        $path = tempnam('/tmp', 'preliminary-ocr-');
        $this->assertIsString($path);
        file_put_contents($path, 'pdf bytes');
        $warning = 'PRELIMINARY FLIGHT PLAN - PAYLOAD ESTIMATED - DO NOT FUEL AIRCRAFT';
        $imagePage = $this->createMock(Page::class);
        $imagePage->expects($this->once())->method('getText')->willReturn('');
        $nativePage = $this->createMock(Page::class);
        $nativePage->expects($this->once())->method('getText')->willReturn('FINAL DEST KORD RELEASED IAW OPS SPEC B044');
        $document = $this->createMock(Document::class);
        $document->expects($this->once())->method('getPages')->willReturn([$imagePage, $nativePage]);
        $parser = $this->createMock(Parser::class);
        $parser->expects($this->once())->method('parseFile')->with($path)->willReturn($document);
        $ocr = $this->createMock(PdfImagePageTextExtractor::class);
        $ocr->expects($this->once())->method('extractPages')->with($path, [0])->willReturn([0 => '***'.$warning.'***KALITTA AIR']);
        $extractor = new FlightPlanTextExtractor($parser, new Repository(new ArrayStore), $ocr);
        $statusExtractor = new ReleaseStatusExtractor;

        try {
            $first = $extractor->extract($path);
            $cached = $extractor->extract($path);

            $this->assertStringStartsWith('FINAL DEST', $first);
            $this->assertSame($first, $cached);
            $this->assertSame(ReleaseStatus::Preliminary, $statusExtractor->extract($first)->status);
            $this->assertSame($warning, $statusExtractor->extract($cached)->sourceWarning);
        } finally {
            unlink($path);
        }
    }

    public function test_it_reads_sanitizes_and_caches_pdf_text_by_content(): void
    {
        $path = tempnam('/tmp', 'flight-plan-text-');
        $this->assertIsString($path);
        file_put_contents($path, 'pdf bytes');

        $document = $this->createMock(Document::class);
        $document->expects($this->once())->method('getText')->willReturn("FLIGHT\x00 PLAN");
        $document->expects($this->once())->method('getPages')->willReturn([]);
        $parser = $this->createMock(Parser::class);
        $parser->expects($this->once())->method('parseFile')->with($path)->willReturn($document);
        $cache = new Repository(new ArrayStore);

        try {
            $first = new FlightPlanTextExtractor($parser, $cache, app(PdfImagePageTextExtractor::class));
            $second = new FlightPlanTextExtractor($parser, $cache, app(PdfImagePageTextExtractor::class));

            $messages = [];
            $progress = function (string $message) use (&$messages): void {
                $messages[] = $message;
            };

            $this->assertSame('FLIGHT PLAN', $first->extract($path, $progress));
            $this->assertSame(['Reading PDF…', 'Extracting text…'], $messages);

            $messages = [];
            $this->assertSame('FLIGHT PLAN', $second->extract($path, $progress));
            $this->assertSame(['Previously extracted text loaded.'], $messages);
        } finally {
            unlink($path);
        }
    }

    public function test_it_translates_pdf_parser_failures(): void
    {
        $log = Log::spy();

        $parser = $this->createMock(Parser::class);
        $parser->expects($this->once())
            ->method('parseFile')
            ->willThrowException(new \RuntimeException('private parser detail /private/upload/path.pdf'));

        $extractor = new FlightPlanTextExtractor(
            $parser,
            new Repository(new ArrayStore),
            app(PdfImagePageTextExtractor::class),
        );

        $this->expectException(FlightRouteNotFoundException::class);
        $this->expectExceptionMessage('The uploaded PDF could not be read. It may be malformed, secured, or image-only.');

        try {
            $extractor->extract('/tmp/missing-flight-plan.pdf');
        } finally {
            $this->assertReceivedOnce($log, 'error')->with('PDF parsing failed', [
                'error_code' => \RuntimeException::class,
            ]);
        }
    }

    public function test_it_appends_ocr_text_from_pages_without_extractable_text(): void
    {
        $path = tempnam('/tmp', 'flight-plan-text-');
        $this->assertIsString($path);
        file_put_contents($path, 'pdf bytes');

        $textPage = $this->createMock(Page::class);
        $textPage->expects($this->once())->method('getText')->willReturn('FLIGHT PLAN');
        $imagePage = $this->createMock(Page::class);
        $imagePage->expects($this->once())->method('getText')->willReturn("\n");

        $document = $this->createMock(Document::class);
        $document->expects($this->never())->method('getText');
        $document->expects($this->once())->method('getPages')->willReturn([$textPage, $imagePage]);

        $parser = $this->createMock(Parser::class);
        $parser->expects($this->once())->method('parseFile')->with($path)->willReturn($document);

        $imagePageTextExtractor = $this->createMock(PdfImagePageTextExtractor::class);
        $imagePageTextExtractor->expects($this->once())
            ->method('extractPages')
            ->with($path, [1])
            ->willReturn([1 => 'General Declaration (Outward/Inward)']);

        try {
            $extractor = new FlightPlanTextExtractor(
                $parser,
                new Repository(new ArrayStore),
                $imagePageTextExtractor,
            );

            $messages = [];
            $this->assertSame(
                "FLIGHT PLAN\nGeneral Declaration (Outward/Inward)",
                $extractor->extract($path, function (string $message) use (&$messages): void {
                    $messages[] = $message;
                }),
            );
            $this->assertSame([
                'Reading PDF…',
                'Extracting text — page 1 of 2…',
                'Extracting text — page 2 of 2…',
                'Extracting text from images — 1 page…',
            ], $messages);
        } finally {
            unlink($path);
        }
    }

    public function test_it_does_not_cache_partial_text_when_ocr_is_unavailable(): void
    {
        $path = tempnam('/tmp', 'flight-plan-text-');
        $this->assertIsString($path);
        file_put_contents($path, 'pdf bytes');

        $imagePage = $this->createMock(Page::class);
        $imagePage->expects($this->exactly(2))->method('getText')->willReturn('');
        $document = $this->createMock(Document::class);
        $document->expects($this->never())->method('getText');
        $document->expects($this->exactly(2))->method('getPages')->willReturn([$imagePage]);
        $parser = $this->createMock(Parser::class);
        $parser->expects($this->exactly(2))->method('parseFile')->with($path)->willReturn($document);
        $imagePageTextExtractor = $this->createMock(PdfImagePageTextExtractor::class);
        $imagePageTextExtractor->expects($this->exactly(2))
            ->method('extractPages')
            ->with($path, [0])
            ->willThrowException(FlightRouteNotFoundException::ocrUnavailable());
        $extractor = new FlightPlanTextExtractor(
            $parser,
            new Repository(new ArrayStore),
            $imagePageTextExtractor,
        );

        try {
            foreach (range(1, 2) as $attempt) {
                try {
                    $extractor->extract($path);
                    $this->fail("OCR attempt {$attempt} should fail.");
                } catch (FlightRouteNotFoundException $exception) {
                    $this->assertSame(
                        'The uploaded PDF contains image-only pages, but OCR is unavailable.',
                        $exception->getMessage(),
                    );
                }
            }
        } finally {
            unlink($path);
        }
    }

    public function test_rasterization_failure_stops_extraction_without_caching_partial_text(): void
    {
        $path = tempnam('/tmp', 'flight-plan-text-');
        $this->assertIsString($path);
        file_put_contents($path, 'pdf bytes');

        $textPage = $this->createMock(Page::class);
        $textPage->expects($this->exactly(2))->method('getText')->willReturn('FLIGHT PLAN');
        $imagePage = $this->createMock(Page::class);
        $imagePage->expects($this->exactly(2))->method('getText')->willReturn('');
        $document = $this->createMock(Document::class);
        $document->expects($this->exactly(2))->method('getPages')->willReturn([$textPage, $imagePage]);
        $parser = $this->createMock(Parser::class);
        $parser->expects($this->exactly(2))->method('parseFile')->with($path)->willReturn($document);
        $imagePageTextExtractor = $this->createMock(PdfImagePageTextExtractor::class);
        $imagePageTextExtractor->expects($this->exactly(2))
            ->method('extractPages')
            ->with($path, [1])
            ->willThrowException(FlightRouteNotFoundException::ocrFailed());
        $extractor = new FlightPlanTextExtractor(
            $parser,
            new Repository(new ArrayStore),
            $imagePageTextExtractor,
        );

        try {
            foreach (range(1, 2) as $attempt) {
                try {
                    $extractor->extract($path);
                    $this->fail("OCR attempt {$attempt} should fail.");
                } catch (FlightRouteNotFoundException $exception) {
                    $this->assertSame(
                        'An image-only page in the uploaded PDF could not be read by OCR.',
                        $exception->getMessage(),
                    );
                }
            }
        } finally {
            unlink($path);
        }
    }

    public function test_image_page_extraction_fails_clearly_without_ocr_dependencies(): void
    {
        config()->set('services.ocr.tesseract_path', '/missing/tesseract');

        $this->expectException(FlightRouteNotFoundException::class);
        $this->expectExceptionMessage('The uploaded PDF contains image-only pages, but OCR is unavailable.');

        app(PdfImagePageTextExtractor::class)->extractPages('/tmp/flight-plan.pdf', [0]);
    }

    public function test_it_records_safe_pdf_page_and_ocr_timing_context(): void
    {
        $path = tempnam('/tmp', 'flight-plan-text-');
        $this->assertIsString($path);
        file_put_contents($path, 'pdf bytes');

        $textPage = $this->createMock(Page::class);
        $textPage->method('getText')->willReturn('FLIGHT PLAN');
        $imagePage = $this->createMock(Page::class);
        $imagePage->method('getText')->willReturn('');
        $document = $this->createMock(Document::class);
        $document->expects($this->never())->method('getText');
        $document->method('getPages')->willReturn([$textPage, $imagePage]);
        $parser = $this->createMock(Parser::class);
        $parser->method('parseFile')->with($path)->willReturn($document);
        $imagePageTextExtractor = $this->createMock(PdfImagePageTextExtractor::class);
        $imagePageTextExtractor->method('extractPages')->with($path, [1])->willReturn([1 => 'PRIVATE OCR CONTENT']);

        $timings = [];
        $debugbar = $this->createMock(LaravelDebugbar::class);
        $debugbar->method('isCollecting')->willReturn(true);
        $debugbar->expects($this->exactly(4))
            ->method('addMeasure')
            ->willReturnCallback(function (
                string $label,
                float $start,
                ?float $end,
                array $context,
                ?string $collector,
                ?string $group,
            ) use (&$timings): void {
                $timings[] = compact('label', 'context', 'collector', 'group');
            });
        $this->app->instance(LaravelDebugbar::class, $debugbar);

        try {
            $extractor = new FlightPlanTextExtractor(
                $parser,
                new Repository(new ArrayStore),
                $imagePageTextExtractor,
            );

            $extractor->extract($path);

            $this->assertSame([
                ['operation' => 'parse_file'],
                ['operation' => 'page_text', 'page_index' => 0, 'page_number' => 1, 'ocr_required' => false],
                ['operation' => 'page_text', 'page_index' => 1, 'page_number' => 2, 'ocr_required' => true],
                ['operation' => 'ocr', 'page_count' => 1],
            ], array_column($timings, 'context'));
            $this->assertSame([
                'Flight plan PDF parse',
                'Flight plan page text extraction',
                'Flight plan page text extraction',
                'Flight plan OCR',
            ], array_column($timings, 'label'));
            $this->assertSame(['time'], array_values(array_unique(array_column($timings, 'collector'))));
            $this->assertSame(['Flight plan extraction'], array_values(array_unique(array_column($timings, 'group'))));
            $this->assertStringNotContainsString('PRIVATE', serialize($timings));
        } finally {
            unlink($path);
        }
    }

    public function test_private_image_only_general_declaration_page_is_detected(): void
    {
        $path = storage_path('app/private/flight_releases/CKS027227SBKP.pdf');

        if (! is_file($path)) {
            $this->markTestSkipped('The private image-only GENDEC fixture is not available.');
        }

        $text = (new FlightPlanTextExtractor(
            new Parser,
            new Repository(new ArrayStore),
            app(PdfImagePageTextExtractor::class),
        ))->extract($path);

        $result = (new GeneralDeclarationExtractor)->extract($text);

        $this->assertTrue($result['data']['section_present']);
    }

    public function test_private_image_only_etops_boundary_page_is_detected(): void
    {
        $path = storage_path('app/private/flight_releases/CKS091918ZSPD-testing.pdf');

        if (! is_file($path)) {
            $this->markTestSkipped('The private image-only ETOPS fixture is not available.');
        }

        $text = (new FlightPlanTextExtractor(
            new Parser,
            new Repository(new ArrayStore),
            app(PdfImagePageTextExtractor::class),
        ))->extract($path);

        $result = (new EtopsRouteExtractor)->extract($text);

        $this->assertSame('N45 54.3 E154 20.0', $result['data']['eent_coordinates']);
        $this->assertSame('N57 51.2 W175 26.2', $result['data']['eexp_coordinates']);
    }

    private function assertReceivedOnce(MockInterface $mock, string $method): VerificationDirector
    {
        return $mock->shouldHaveReceived($method)->once();
    }
}
