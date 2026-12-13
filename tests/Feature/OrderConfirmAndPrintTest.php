<?php

namespace Tests\Feature;

use App\Actions\PlaceOrderAction;
use App\Enums\OrderStatus;
use App\Models\OrderModel;
use App\Models\OrderStatusLogModel;
use App\Models\UserModel;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Testing\TestResponse;
use Spatie\Permission\Models\Permission;
use Tests\Support\ShopFixtures;
use Tests\TestCase;

/**
 * Confirming a new order from the admin order page, and the two PDFs of an
 * order: the customer's invoice and the shop's packing copy.
 */
class OrderConfirmAndPrintTest extends TestCase
{
    use RefreshDatabase;
    use ShopFixtures;

    private UserModel $customer;

    private ?UserModel $admin = null;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seedLookupTables();
        $this->customer = $this->makeUser();
    }

    private function codOrder(): OrderModel
    {
        $product = $this->makeProduct(slug: 'giay-xac-nhan', stock: 5);

        return app(PlaceOrderAction::class)->execute(
            $this->customer,
            [$this->cartLine($product, 1)],
            null,
            $this->makeAddress($this->customer),
            ['payment' => 'cod', 'note_customer' => null],
        );
    }

    private function orderAdmin(): UserModel
    {
        if ($this->admin === null) {
            $this->admin = $this->makeUser(email: 'donhang@example.test', username: 'quanlydon', role: 1);
            $this->admin->givePermissionTo(Permission::findOrCreate('Quản trị Đơn hàng', 'web'));
        }

        return $this->admin;
    }

    private function confirm(OrderModel $order): TestResponse
    {
        return $this->actingAs($this->orderAdmin())
            ->put(route('order.update', $order->order_id), ['note' => '', 'action' => 'confirm']);
    }

    private function assertPdf(TestResponse $response): void
    {
        $response->assertOk();
        $this->assertStringStartsWith('application/pdf', (string) $response->headers->get('Content-Type'));
        $this->assertStringStartsWith('%PDF', (string) $response->getContent());
    }

    // TC-B09-1
    public function test_xac_nhan_don_cod_moi_thi_don_da_xac_nhan_va_ghi_log_quan_tri(): void
    {
        $order = $this->codOrder();

        $this->confirm($order)->assertSessionHas('message', 'Cảm ơn bạn đã xác nhận');

        $this->assertTrue($order->fresh()->hasStatus(OrderStatus::Confirmed));
        $log = OrderStatusLogModel::where('order_id', $order->order_id)->latest('log_id')->firstOrFail();
        $this->assertSame(OrderStatusLogModel::ACTOR_ADMIN, $log->actor);
        $this->assertSame(OrderStatus::Confirmed, $log->to_status);
    }

    // TC-B09-2
    public function test_xac_nhan_lai_don_da_xac_nhan_thi_bi_tu_choi_va_trang_thai_giu_nguyen(): void
    {
        $order = $this->codOrder();
        $this->confirm($order);
        $logs = OrderStatusLogModel::where('order_id', $order->order_id)->count();

        $this->confirm($order)->assertSessionHas('message', 'Chỉ đơn hàng mới mới cần xác nhận!');

        $this->assertTrue($order->fresh()->hasStatus(OrderStatus::Confirmed));
        $this->assertSame($logs, OrderStatusLogModel::where('order_id', $order->order_id)->count());
    }

    // TC-B22-1
    public function test_chu_don_mo_link_in_hoa_don_thi_nhan_file_pdf(): void
    {
        $order = $this->codOrder();

        $this->assertPdf($this->actingAs($this->customer)->get('/in-don-hang/'.$order->order_code));
    }

    // TC-B22-1 guard
    public function test_nguoi_khac_khong_in_duoc_hoa_don_cua_don_khong_phai_cua_minh(): void
    {
        $order = $this->codOrder();
        $stranger = $this->makeUser(email: 'nguoila@example.test', username: 'nguoila');

        $this->actingAs($stranger)->get('/in-don-hang/'.$order->order_code)
            ->assertRedirect()
            ->assertSessionHas('message', 'Bạn chỉ được quyền xuất hóa đơn của bạn !');
    }

    // TC-B23-1
    public function test_nhan_vien_in_don_bang_ma_da_ma_hoa_thi_nhan_file_pdf(): void
    {
        $order = $this->codOrder();

        $this->assertPdf($this->actingAs($this->orderAdmin())->get(route('order.print', encrypt($order->order_id))));
    }

    // TC-B23-2
    public function test_ma_in_don_bi_sua_thi_ve_danh_sach_don_voi_thong_bao_khong_ton_tai(): void
    {
        $this->actingAs($this->orderAdmin())->get(route('order.print', 'ma-da-bi-sua'))
            ->assertRedirect(url('admin/order'))
            ->assertSessionHas('message', 'Đơn hàng không tồn tại');
    }
}
