<?php

namespace Tests\Unit\Services\FlightPlan;

use App\Services\FlightPlan\TafTimeMatcher;
use Carbon\CarbonImmutable;
use PHPUnit\Framework\TestCase;

class TafTimeMatcherTest extends TestCase
{
    private const string PANC_LATEST = "TAF PANC 120549Z 1206/1312 33010KT P6SM SCT020 OVC120\nFM120800 33010KT P6SM BKN090 WS020/14040KT\nFM121200 35012G24KT P6SM VCSH SCT035 BKN050\nFM122200 01008G18KT 6SM -SN BR SCT015 OVC035";

    private const string PANC_EARLIER = "TAF PANC 112334Z 1200/1306 33009KT P6SM SCT050 OVC090 WS015/12035KT\nFM120300 33010KT P6SM BKN090 WS020/14050KT\nFM121200 35012KT P6SM SCT035 BKN050";

    private const string KMIA_LATEST = "TAF KMIA 120523Z 1206/1312 VRB04KT P6SM FEW030 SCT250\nFM121500 10012G22KT P6SM SCT030 SCT050\nFM130000 10010KT P6SM SCT030 SCT250";

    private const string KMIA_EARLIER = "TAF KMIA 120318Z 1203/1306 VRB04KT P6SM FEW030\nFM121400 09012G22KT P6SM SCT030 SCT050";

    private const string KRSW_LATEST = "TAF KRSW 120520Z 1206/1306 04004KT P6SM SKC\nFM121400 10011KT P6SM SKC\nFM130000 10005KT P6SM BKN200";

    private const string KRSW_EARLIER = "TAF KRSW 112322Z 1200/1224 02006KT P6SM SKC\nFM121400 09011KT P6SM SKC";

    public function test_it_marks_the_opening_and_fm_block_in_effect_for_the_cks241_release(): void
    {
        $this->assertSame([
            [0, 'TAF PANC 120549Z 1206/1312 33010KT P6SM SCT020 OVC120', TafTimeMatcher::SUPERSEDED_OPENING],
            [0, 'FM120800 33010KT P6SM BKN090 WS020/14040KT', TafTimeMatcher::PRIMARY],
        ], $this->marked([self::PANC_LATEST, self::PANC_EARLIER], '2026-12-12T10:20:00Z'));

        $this->assertSame([
            [1, 'TAF KMIA 120523Z 1206/1312 VRB04KT P6SM FEW030 SCT250', TafTimeMatcher::SUPERSEDED_OPENING],
            [1, 'FM121500 10012G22KT P6SM SCT030 SCT050', TafTimeMatcher::PRIMARY],
        ], $this->marked([self::KMIA_EARLIER, self::KMIA_LATEST], '2026-12-12T18:01:00Z'));

        $this->assertSame([
            [0, 'TAF KRSW 120520Z 1206/1306 04004KT P6SM SKC', TafTimeMatcher::SUPERSEDED_OPENING],
            [0, 'FM121400 10011KT P6SM SKC', TafTimeMatcher::PRIMARY],
        ], $this->marked([self::KRSW_LATEST, self::KRSW_EARLIER], '2026-12-12T18:01:00Z'));
    }

    public function test_the_opening_block_is_in_effect_before_the_first_fm_group_and_an_fm_start_belongs_to_the_new_group(): void
    {
        $this->assertSame([
            [0, 'TAF PANC 120549Z 1206/1312 33010KT P6SM SCT020 OVC120', TafTimeMatcher::PRIMARY],
        ], $this->marked([self::PANC_LATEST], '2026-12-12T07:59:00Z'));

        $this->assertSame(
            'FM120800 33010KT P6SM BKN090 WS020/14040KT',
            $this->marked([self::PANC_LATEST], '2026-12-12T08:00:00Z')[1][1],
        );
        $this->assertSame(
            'FM121200 35012G24KT P6SM VCSH SCT035 BKN050',
            $this->marked([self::PANC_LATEST], '2026-12-12T12:00:00Z')[1][1],
        );
    }

    public function test_it_resolves_day_numbers_across_a_month_and_year_end_and_reads_hour_24_as_the_next_day(): void
    {
        $taf = "TAF KJFK 311740Z 3118/0124 31010KT P6SM BKN040\nFM010200 34012KT P6SM SCT050";

        $this->assertSame(
            [[0, 'FM010200 34012KT P6SM SCT050', TafTimeMatcher::PRIMARY]],
            array_values(array_filter($this->marked([$taf], '2027-01-01T03:00:00Z', '2026-12-31'), fn (array $mark): bool => $mark[2] === TafTimeMatcher::PRIMARY)),
        );
        $this->assertSame(0, $this->match([$taf], '2027-01-01T23:59:00Z', '2026-12-31')['matchedIndex']);
        $this->assertNull($this->match([$taf], '2027-01-02T00:00:00Z', '2026-12-31')['matchedIndex']);

        $this->assertSame(0, $this->match([self::KRSW_EARLIER], '2026-12-12T23:59:00Z')['matchedIndex']);
        $this->assertNull($this->match([self::KRSW_EARLIER], '2026-12-13T00:00:00Z')['matchedIndex']);
    }

    public function test_tempo_prob_and_becmg_blocks_are_marked_only_while_they_apply(): void
    {
        $taf = "TAF AMD KAAA 120520Z 1206/1306 18010KT P6SM SCT030\nBECMG 1209/1211 22015KT\nTEMPO 1208/1212 3SM BR\nPROB30 TEMPO 1210/1214 1SM TSRA\nFM121600 25010KT P6SM SKC";

        $this->assertSame([
            [0, 'TAF AMD KAAA 120520Z 1206/1306 18010KT P6SM SCT030', TafTimeMatcher::PRIMARY],
            [0, 'BECMG 1209/1211 22015KT', TafTimeMatcher::ALSO_APPLIES],
            [0, 'TEMPO 1208/1212 3SM BR', TafTimeMatcher::ALSO_APPLIES],
            [0, 'PROB30 TEMPO 1210/1214 1SM TSRA', TafTimeMatcher::ALSO_APPLIES],
        ], $this->marked([$taf], '2026-12-12T11:00:00Z'));

        $this->assertSame([
            [0, 'TAF AMD KAAA 120520Z 1206/1306 18010KT P6SM SCT030', TafTimeMatcher::PRIMARY],
            [0, 'BECMG 1209/1211 22015KT', TafTimeMatcher::ALSO_APPLIES],
            [0, 'PROB30 TEMPO 1210/1214 1SM TSRA', TafTimeMatcher::ALSO_APPLIES],
        ], $this->marked([$taf], '2026-12-12T12:00:00Z'));

        $this->assertSame([
            [0, 'TAF AMD KAAA 120520Z 1206/1306 18010KT P6SM SCT030', TafTimeMatcher::SUPERSEDED_OPENING],
            [0, 'FM121600 25010KT P6SM SKC', TafTimeMatcher::PRIMARY],
        ], $this->marked([$taf], '2026-12-12T17:00:00Z'));
    }

    public function test_it_marks_nothing_when_no_taf_covers_the_time_or_the_time_is_missing(): void
    {
        $uncovered = $this->match([self::KMIA_LATEST, self::KMIA_EARLIER], '2026-12-13T12:00:00Z');

        $this->assertNull($uncovered['matchedIndex']);
        $this->assertFalse($uncovered['hasUnreadable']);
        $this->assertSame([], $this->marks($uncovered));

        $withoutTime = (new TafTimeMatcher)->match([self::KMIA_LATEST], null, CarbonImmutable::parse('2026-12-12'));
        $this->assertNull($withoutTime['matchedIndex']);
        $this->assertSame([[['text' => self::KMIA_LATEST, 'emphasis' => null]]], $withoutTime['segments']);
    }

    public function test_unreadable_text_is_returned_unmarked_and_never_chosen(): void
    {
        $unreadable = [
            'TAF KMIA 12052 VRB04KT P6SM',
            "TAF COR KMIA 120600Z 1206/1312 VRB04KT P6SM FEW030\nFM129960 10012KT P6SM",
            "TAF KMIA 120700Z 1206/1312 VRB04KT\nTEMPO 1214/1210 3SM BR",
        ];
        $result = $this->match([...$unreadable, self::KMIA_LATEST], '2026-12-12T18:01:00Z');

        $this->assertTrue($result['hasUnreadable']);
        $this->assertSame(3, $result['matchedIndex']);
        foreach ($unreadable as $index => $taf) {
            $this->assertSame([['text' => $taf, 'emphasis' => null]], $result['segments'][$index]);
        }
    }

    public function test_segments_keep_the_raw_text_and_its_order(): void
    {
        foreach ([self::PANC_LATEST, self::KMIA_LATEST, self::KRSW_EARLIER] as $taf) {
            $segments = $this->match([$taf], '2026-12-12T18:01:00Z')['segments'][0];

            $this->assertSame($taf, implode('', array_column($segments, 'text')));
        }
    }

    /**
     * @param  list<string>  $tafs
     * @return array{matchedIndex: ?int, hasUnreadable: bool, segments: list<list<array{text: string, emphasis: ?string}>>}
     */
    private function match(array $tafs, string $time, string $releaseDate = '2026-12-12'): array
    {
        return (new TafTimeMatcher)->match($tafs, CarbonImmutable::parse($time), CarbonImmutable::parse($releaseDate));
    }

    /**
     * @param  list<string>  $tafs
     * @return list<array{0: int, 1: string, 2: string}>
     */
    private function marked(array $tafs, string $time, string $releaseDate = '2026-12-12'): array
    {
        return $this->marks($this->match($tafs, $time, $releaseDate));
    }

    /**
     * @param  array{matchedIndex: ?int, hasUnreadable: bool, segments: list<list<array{text: string, emphasis: ?string}>>}  $result
     * @return list<array{0: int, 1: string, 2: string}>
     */
    private function marks(array $result): array
    {
        $marks = [];

        foreach ($result['segments'] as $index => $segments) {
            foreach ($segments as $segment) {
                if ($segment['emphasis'] !== null) {
                    $marks[] = [$index, $segment['text'], $segment['emphasis']];
                }
            }
        }

        return $marks;
    }
}
