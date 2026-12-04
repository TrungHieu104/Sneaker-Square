<?php

namespace Tests\Unit;

use App\Services\FootSize;
use PHPUnit\Framework\TestCase;

class FootSizeTest extends TestCase
{
    public function test_chan_245mm_vua_khit_size_39(): void
    {
        $this->assertSame(39, (new FootSize)->sizeFor(245));
    }

    public function test_dai_hon_1mm_nhay_len_size_40(): void
    {
        $this->assertSame(40, (new FootSize)->sizeFor(246));
    }

    public function test_bien_duoi_min_mm_cho_size_35(): void
    {
        $service = new FootSize;
        $ranges = $service->ranges();

        $this->assertArrayHasKey(FootSize::MIN_SIZE, $ranges);
        $this->assertSame(FootSize::MIN_SIZE, $service->sizeFor($ranges[FootSize::MIN_SIZE]['from']));
    }

    public function test_bien_tren_max_mm_khong_vuot_qua_max_size(): void
    {
        $service = new FootSize;
        $ranges = $service->ranges();

        $this->assertArrayHasKey(FootSize::MAX_SIZE, $ranges);
        $this->assertSame(FootSize::MAX_SIZE, $service->sizeFor($ranges[FootSize::MAX_SIZE]['to']));
    }

    public function test_chart_khop_voi_gia_tri_to_cua_ranges(): void
    {
        $service = new FootSize;
        $chart = $service->chart();
        $ranges = $service->ranges();

        $this->assertCount(count($ranges), $chart);
        foreach ($ranges as $size => $range) {
            $this->assertSame($range['to'], $chart[$size]);
            $this->assertSame(0, $range['asian'] % FootSize::ASIAN_STEP_MM);
        }
    }

    public function test_ca_am_chieu_dai_ngoai_khoang_min_max(): void
    {
        $service = new FootSize;

        $this->assertLessThan(FootSize::MIN_SIZE, $service->sizeFor(100));
        $this->assertGreaterThan(FootSize::MAX_SIZE, $service->sizeFor(400));
    }
}
