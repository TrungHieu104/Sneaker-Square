<?php

namespace Tests\Unit;

use App\Enums\OrderStatus;
use PHPUnit\Framework\TestCase;

class OrderStatusTest extends TestCase
{
    public function test_moi_trang_thai_deu_co_label_color_va_badge(): void
    {
        foreach (OrderStatus::cases() as $status) {
            $this->assertNotEmpty($status->label());
            $this->assertNotEmpty($status->color());
            $this->assertNotEmpty($status->badge());
        }
    }

    public function test_is_on_the_road_chi_dung_khi_dang_giao_hoac_da_giao(): void
    {
        $this->assertTrue(OrderStatus::Delivering->isOnTheRoad());
        $this->assertTrue(OrderStatus::Delivered->isOnTheRoad());

        $this->assertFalse(OrderStatus::New->isOnTheRoad());
        $this->assertFalse(OrderStatus::Completed->isOnTheRoad());
        $this->assertFalse(OrderStatus::Cancelled->isOnTheRoad());
    }

    public function test_is_accepted_loai_tru_new_va_cancelled(): void
    {
        $this->assertFalse(OrderStatus::New->isAccepted());
        $this->assertFalse(OrderStatus::Cancelled->isAccepted());

        $this->assertTrue(OrderStatus::Confirmed->isAccepted());
        $this->assertTrue(OrderStatus::CancelRequested->isAccepted());
        $this->assertTrue(OrderStatus::Completed->isAccepted());
    }

    public function test_is_coming_back_va_coming_back_khop_nhau(): void
    {
        $comingBack = OrderStatus::comingBack();

        foreach (OrderStatus::cases() as $status) {
            $this->assertSame(
                in_array($status, $comingBack, true),
                $status->isComingBack()
            );
        }
    }

    public function test_is_final_chi_dung_cho_trang_thai_ket_thuc(): void
    {
        $this->assertTrue(OrderStatus::Completed->isFinal());
        $this->assertTrue(OrderStatus::Returned->isFinal());
        $this->assertTrue(OrderStatus::PartiallyReturned->isFinal());
        $this->assertTrue(OrderStatus::Cancelled->isFinal());

        $this->assertFalse(OrderStatus::New->isFinal());
        $this->assertFalse(OrderStatus::Confirmed->isFinal());
        $this->assertFalse(OrderStatus::Delivering->isFinal());
        $this->assertFalse(OrderStatus::Returning->isFinal());
    }
}
