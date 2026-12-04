<?php

namespace Tests\Unit;

use App\Enums\CustomerSegment;
use PHPUnit\Framework\TestCase;

class CustomerSegmentTest extends TestCase
{
    public function test_rfm_top_scores_la_khach_than_thiet(): void
    {
        $this->assertSame(CustomerSegment::Loyal, CustomerSegment::fromScores(3, 3, 3));
    }

    public function test_rfm_moi_mua_it_don_la_tiem_nang(): void
    {
        $this->assertSame(CustomerSegment::Promising, CustomerSegment::fromScores(3, 1, 1));
        $this->assertSame(CustomerSegment::Promising, CustomerSegment::fromScores(3, 1, 3));
    }

    public function test_rfm_lau_chua_quay_lai_nhieu_don_la_sap_roi_bo(): void
    {
        $this->assertSame(CustomerSegment::AtRisk, CustomerSegment::fromScores(1, 3, 3));
    }

    public function test_rfm_low_scores_la_da_roi_bo_va_chi_tang_mot_lan(): void
    {
        $lost = CustomerSegment::fromScores(1, 1, 1);

        $this->assertSame(CustomerSegment::Lost, $lost);
        $this->assertTrue($lost->isOfferedOnce());
        $this->assertFalse(CustomerSegment::Loyal->isOfferedOnce());
    }

    public function test_rfm_cac_to_hop_con_lai_la_khach_thuong(): void
    {
        $this->assertSame(CustomerSegment::Regular, CustomerSegment::fromScores(2, 2, 2));
        $this->assertSame(CustomerSegment::Regular, CustomerSegment::fromScores(1, 2, 3));
    }

    public function test_moi_nhom_deu_co_label_criteria_badge_va_mau(): void
    {
        foreach (CustomerSegment::cases() as $segment) {
            $this->assertNotEmpty($segment->label());
            $this->assertNotEmpty($segment->criteria());
            $this->assertNotEmpty($segment->badgeClass());
            $this->assertStringStartsWith('#', $segment->chartColour());
        }
    }
}
