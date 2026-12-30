<?php

namespace Tests\Unit;

use App\Services\Clients\AirlineCodeLookupClient;
use Tests\TestCase;

class AirlineCodeLookupClientTest extends TestCase
{
    /** Each deprecation is handled by the framework, which made this file take seconds to read. */
    public function test_reading_the_airline_file_raises_no_deprecations(): void
    {
        $deprecations = [];
        set_error_handler(static function (int $level, string $message) use (&$deprecations): bool {
            $deprecations[] = $message;

            return true;
        }, E_DEPRECATED);

        try {
            $code = (new AirlineCodeLookupClient)->icaoCodeForIataCode('CX');
        } finally {
            restore_error_handler();
        }

        $this->assertSame('CPA', $code);
        $this->assertSame([], $deprecations);
    }
}
