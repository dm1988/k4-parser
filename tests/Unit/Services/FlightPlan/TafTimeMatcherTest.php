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

    private const string VHHH_LATEST = "TAF VHHH 022300Z 0300/0406 06010KT 9999 FEW030 TX28/0306Z TX27/0406Z TN23/0323Z\nBECMG 0303/0305 27010KT\nBECMG 0309/0311 09010KT\nTEMPO 0402/0406 10015G25KT";

    private const string PANC_DECEMBER_3 = "TAF PANC 022327Z 0300/0406 VRB03KT P6SM SCT030 BKN060\nTEMPO 0300/0302 6SM BR SCT006 BKN030\nFM030400 02004KT P6SM SCT070 BKN200\nFM031700 33008KT P6SM SCT050 OVC070 WS020/11025KT\nFM032200 02006KT 6SM -SNRA BKN045\nFM040100 VRB04KT P6SM VCSH FEW015 SCT025 BKN040";

    private const string PAED_LATEST = "TAF PAED 022206Z 0222/0404 20006KT 9999 VCSH SCT006 BKN014 BKN050 620408 QNH2925INS\nTEMPO 0222/0302 4800 BR BKN006\nBECMG 0301/0302 02009KT 9999 NSW SCT015 BKN050 620602 510306 QNH2928INS\nBECMG 0305/0306 01009KT 9999 FEW050 BKN080 520306 QNH2925INS\nBECMG 0312/0313 01010G20KT 9999 BKN025 BKN100 620254 520302 550505 QNH2874INS\nBECMG 0400/0401 36009KT 9000 -RASN BKN015 620159 QNH2879INS TXM02/0223Z TNM09/0311Z";

    private const string PAED_EARLIER = "TAF PAED 022200Z 0222/0404 20006KT 9999 VCSH SCT006 BKN050 620503 QNH2925INS\nTEMPO 0222/0302 4800 BR BKN006\nBECMG 0301/0302 02009KT 9999 NSW SCT015 BKN050 620602 510306 QNH2928INS";

    public function test_it_marks_the_opening_and_fm_block_in_effect_for_the_cks241_release(): void
    {
        $this->assertSame([
            [0, 'TAF PANC 120549Z 1206/1312 33010KT P6SM SCT020 OVC120', TafTimeMatcher::SUPERSEDED],
            [0, 'FM120800 33010KT P6SM BKN090 WS020/14040KT', TafTimeMatcher::PRIMARY],
        ], $this->marked([self::PANC_LATEST, self::PANC_EARLIER], '2026-12-12T10:20:00Z'));

        $this->assertSame([
            [1, 'TAF KMIA 120523Z 1206/1312 VRB04KT P6SM FEW030 SCT250', TafTimeMatcher::SUPERSEDED],
            [1, 'FM121500 10012G22KT P6SM SCT030 SCT050', TafTimeMatcher::PRIMARY],
        ], $this->marked([self::KMIA_EARLIER, self::KMIA_LATEST], '2026-12-12T18:01:00Z'));

        $this->assertSame([
            [0, 'TAF KRSW 120520Z 1206/1306 04004KT P6SM SKC', TafTimeMatcher::SUPERSEDED],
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
            [0, 'BECMG 1209/1211 22015KT', TafTimeMatcher::PRIMARY],
            [0, 'TEMPO 1208/1212 3SM BR', TafTimeMatcher::ALSO_APPLIES],
            [0, 'PROB30 TEMPO 1210/1214 1SM TSRA', TafTimeMatcher::ALSO_APPLIES],
        ], $this->marked([$taf], '2026-12-12T11:00:00Z'));

        $this->assertSame([
            [0, 'TAF AMD KAAA 120520Z 1206/1306 18010KT P6SM SCT030', TafTimeMatcher::PRIMARY],
            [0, 'BECMG 1209/1211 22015KT', TafTimeMatcher::PRIMARY],
            [0, 'PROB30 TEMPO 1210/1214 1SM TSRA', TafTimeMatcher::ALSO_APPLIES],
        ], $this->marked([$taf], '2026-12-12T12:00:00Z'));

        $this->assertSame([
            [0, 'TAF AMD KAAA 120520Z 1206/1306 18010KT P6SM SCT030', TafTimeMatcher::SUPERSEDED],
            [0, 'FM121600 25010KT P6SM SKC', TafTimeMatcher::PRIMARY],
        ], $this->marked([$taf], '2026-12-12T17:00:00Z'));
    }

    public function test_a_finished_becmg_that_restates_wind_visibility_and_cloud_replaces_the_earlier_blocks_for_the_vhhh_panc_release(): void
    {
        $paed = $this->match([self::PAED_LATEST, self::PAED_EARLIER], '2026-12-03T11:51:00Z', '2026-12-03');

        $this->assertSame([
            [0, 'TAF PAED 022206Z 0222/0404 20006KT 9999 VCSH SCT006 BKN014 BKN050 620408 QNH2925INS', TafTimeMatcher::SUPERSEDED],
            [0, 'BECMG 0301/0302 02009KT 9999 NSW SCT015 BKN050 620602 510306 QNH2928INS', TafTimeMatcher::SUPERSEDED],
            [0, 'BECMG 0305/0306 01009KT 9999 FEW050 BKN080 520306 QNH2925INS', TafTimeMatcher::PRIMARY],
        ], $this->marks($paed));
        $this->assertEquals(CarbonImmutable::parse('2026-12-03T12:00:00Z'), $paed['nextChangeAt']);

        $vhhh = $this->match([self::VHHH_LATEST], '2026-12-03T02:25:00Z', '2026-12-03');
        $this->assertSame([
            [0, 'TAF VHHH 022300Z 0300/0406 06010KT 9999 FEW030 TX28/0306Z TX27/0406Z TN23/0323Z', TafTimeMatcher::PRIMARY],
        ], $this->marks($vhhh));
        $this->assertEquals(CarbonImmutable::parse('2026-12-03T03:00:00Z'), $vhhh['nextChangeAt']);

        $panc = $this->match([self::PANC_DECEMBER_3], '2026-12-03T11:51:00Z', '2026-12-03');
        $this->assertSame([
            [0, 'TAF PANC 022327Z 0300/0406 VRB03KT P6SM SCT030 BKN060', TafTimeMatcher::SUPERSEDED],
            [0, 'FM030400 02004KT P6SM SCT070 BKN200', TafTimeMatcher::PRIMARY],
        ], $this->marks($panc));
        $this->assertNull($panc['nextChangeAt'], 'FM031700 is more than two hours after 1151Z.');
    }

    public function test_a_becmg_is_unmarked_before_it_starts_and_leaves_earlier_conditions_in_effect_while_in_progress_or_partial(): void
    {
        $this->assertSame([
            [0, 'TAF PAED 022206Z 0222/0404 20006KT 9999 VCSH SCT006 BKN014 BKN050 620408 QNH2925INS', TafTimeMatcher::SUPERSEDED],
            [0, 'BECMG 0301/0302 02009KT 9999 NSW SCT015 BKN050 620602 510306 QNH2928INS', TafTimeMatcher::PRIMARY],
        ], $this->marked([self::PAED_LATEST], '2026-12-03T04:59:00Z', '2026-12-03'));

        $this->assertSame([
            [0, 'TAF PAED 022206Z 0222/0404 20006KT 9999 VCSH SCT006 BKN014 BKN050 620408 QNH2925INS', TafTimeMatcher::SUPERSEDED],
            [0, 'BECMG 0301/0302 02009KT 9999 NSW SCT015 BKN050 620602 510306 QNH2928INS', TafTimeMatcher::PRIMARY],
            [0, 'BECMG 0305/0306 01009KT 9999 FEW050 BKN080 520306 QNH2925INS', TafTimeMatcher::PRIMARY],
        ], $this->marked([self::PAED_LATEST], '2026-12-03T05:30:00Z', '2026-12-03'));

        $this->assertSame([
            [0, 'TAF VHHH 022300Z 0300/0406 06010KT 9999 FEW030 TX28/0306Z TX27/0406Z TN23/0323Z', TafTimeMatcher::PRIMARY],
            [0, 'BECMG 0303/0305 27010KT', TafTimeMatcher::PRIMARY],
        ], $this->marked([self::VHHH_LATEST], '2026-12-03T06:00:00Z', '2026-12-03'));
    }

    public function test_an_active_tempo_is_marked_as_temporary_alongside_the_conditions_in_effect(): void
    {
        $result = $this->match([self::PANC_DECEMBER_3], '2026-12-03T01:00:00Z', '2026-12-03');

        $this->assertSame([
            [0, 'TAF PANC 022327Z 0300/0406 VRB03KT P6SM SCT030 BKN060', TafTimeMatcher::PRIMARY],
            [0, 'TEMPO 0300/0302 6SM BR SCT006 BKN030', TafTimeMatcher::ALSO_APPLIES],
        ], $this->marks($result));
        $this->assertSame('tempo', $result['segments'][0][2]['kind']);
        $this->assertSame([], array_slice($this->marked([self::PANC_DECEMBER_3], '2026-12-03T02:00:00Z', '2026-12-03'), 1));
    }

    public function test_it_marks_nothing_when_no_taf_covers_the_time_or_the_time_is_missing(): void
    {
        $uncovered = $this->match([self::KMIA_LATEST, self::KMIA_EARLIER], '2026-12-13T12:00:00Z');

        $this->assertNull($uncovered['matchedIndex']);
        $this->assertFalse($uncovered['hasUnreadable']);
        $this->assertSame([], $this->marks($uncovered));

        $withoutTime = (new TafTimeMatcher)->match([self::KMIA_LATEST], null, CarbonImmutable::parse('2026-12-12'));
        $this->assertNull($withoutTime['matchedIndex']);
        $this->assertSame([[['text' => self::KMIA_LATEST, 'emphasis' => null, 'kind' => null]]], $withoutTime['segments']);
        $this->assertNull($withoutTime['nextChangeAt']);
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
            $this->assertSame([['text' => $taf, 'emphasis' => null, 'kind' => null]], $result['segments'][$index]);
        }
    }

    public function test_a_change_group_with_an_unreadable_time_leaves_the_report_unmarked(): void
    {
        foreach (['TAF KMIA 120520Z 1206/1312 VRB04KT P6SM FM1208 10012KT', "TAF KMIA 120520Z 1206/1312 VRB04KT P6SM\nBECMG 1214 10012KT"] as $taf) {
            $result = $this->match([$taf], '2026-12-12T18:01:00Z');

            $this->assertTrue($result['hasUnreadable']);
            $this->assertNull($result['matchedIndex']);
            $this->assertSame([['text' => $taf, 'emphasis' => null, 'kind' => null]], $result['segments'][0]);
        }
    }

    public function test_a_station_whose_code_starts_like_a_change_group_is_still_read(): void
    {
        $result = $this->match(["TAF FMEE 120500Z 1206/1312 12010KT 9999 FEW020\nFM121500 14012KT 9999 SCT025"], '2026-12-12T18:01:00Z');

        $this->assertFalse($result['hasUnreadable']);
        $this->assertSame(0, $result['matchedIndex']);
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
     * @return array{matchedIndex: ?int, hasUnreadable: bool, nextChangeAt: ?CarbonImmutable, segments: list<list<array{text: string, emphasis: ?string, kind: ?string}>>}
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
     * @param  array{matchedIndex: ?int, hasUnreadable: bool, nextChangeAt: ?CarbonImmutable, segments: list<list<array{text: string, emphasis: ?string, kind: ?string}>>}  $result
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
