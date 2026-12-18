<?php

namespace Tests\Feature;

use App\Models\User;
use Tests\TestCase;

class GuidePageTest extends TestCase
{
    public function test_authenticated_users_can_view_the_detailed_user_guide(): void
    {
        $this->actingAs(User::factory()->make())
            ->get(route('guide.index'))
            ->assertOk()
            ->assertSee('Hướng dẫn sử dụng DLNH ERP')
            ->assertSee('Sơ đồ tổng quan chức năng nghiệp vụ DLNH ERP')
            ->assertSee('/images/erp-business-workflow.svg', false)
            ->assertSee('Kế hoạch sản xuất bù')
            ->assertSee('FEFO')
            ->assertSee('phải ghi lý do')
            ->assertSee('Mua hàng và nhận hàng')
            ->assertSee('Tiếp nhận hàng khách trả và xử lý QC')
            ->assertSee('In Nhãn Tay')
            ->assertSee('QA → Danh mục → Sản phẩm')
            ->assertDontSee('Kinh doanh → Sản phẩm')
            ->assertSee('Phân loại', false)
            ->assertSee('Kho → Nhập kho vật tư QC đạt')
            ->assertSee('QC kiểm tra cảm quan, rồi kiểm nghiệm nếu cần')
            ->assertSee('QC duyệt PKN; QA ban hành lô riêng')
            ->assertSee('lô thành phẩm chưa có PKN đạt, QC duyệt phiếu và QA ban hành')
            ->assertDontSee('Kho → Nhận đơn mua nguyên liệu')
            ->assertDontSee('QC → Phiếu kiểm nghiệm (PKN)')
            ->assertSee('Hướng dẫn chung</span>', false);
    }

    public function test_user_guide_requires_authentication(): void
    {
        $this->get(route('guide.index'))
            ->assertRedirect(route('login'));
    }
}
