<?php

namespace Tests\Unit\Services\Logbook;

use App\Services\Logbook\LogbookDuration;
use PHPUnit\Framework\Attributes\TestWith;
use PHPUnit\Framework\TestCase;

class LogbookDurationTest extends TestCase
{
    #[TestWith(['6:42', 24120])]
    #[TestWith(['6.7', 24120])]
    #[TestWith(['0.01', 36])]
    #[TestWith(['.5', 1800])]
    #[TestWith(['0', 0])]
    #[TestWith(['0:00', 0])]
    #[TestWith(['', null])]
    #[TestWith(['6:60', null])]
    #[TestWith(['six', null])]
    #[TestWith(['-1', null])]
    public function test_input_becomes_whole_seconds_and_blank_stays_unknown(string $input, ?int $seconds): void
    {
        $this->assertSame($seconds, LogbookDuration::seconds($input));
    }

    public function test_display_rounds_only_after_summing(): void
    {
        $sum = LogbookDuration::seconds('0.01') * 3;

        $this->assertSame(108, $sum);
        $this->assertSame('0:02', LogbookDuration::clock($sum));
        $this->assertSame('0.03', LogbookDuration::decimal($sum));
        $this->assertSame('', LogbookDuration::clock(null));
        $this->assertSame('0:00', LogbookDuration::clock(0));
    }
}
