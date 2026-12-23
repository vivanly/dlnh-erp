<?php

namespace Database\Seeders;

use App\Models\Customer;
use App\Models\Ppcb;
use Illuminate\Database\Seeder;

class CustomerPpcbSeeder extends Seeder
{
    public function run(): void
    {
        // Create customers
        $customers = [
            ['code' => 'KH001', 'name' => 'Công ty ABC', 'email' => 'abc@company.com', 'phone' => '0901234567', 'type' => 'wholesale', 'is_active' => true],
            ['code' => 'KH002', 'name' => 'Công ty XYZ', 'email' => 'xyz@company.com', 'phone' => '0902345678', 'type' => 'retail', 'is_active' => true],
        ];

        foreach ($customers as $data) {
            Customer::firstOrCreate(['code' => $data['code']], $data);
        }

        // Create PPCBs
        $ppcbs = [
            ['ma' => 'PP001', 'ten_ppcb' => 'Đóng gói bình thường', 'ghi_chu' => 'Đóng gói tiêu chuẩn'],
            ['ma' => 'PP002', 'ten_ppcb' => 'Đóng gói cao cấp', 'ghi_chu' => 'Đóng gói sang trọng'],
            ['ma' => 'PP003', 'ten_ppcb' => 'Đóng gói nhỏ', 'ghi_chu' => 'Đóng gói du lịch'],
        ];

        foreach ($ppcbs as $data) {
            Ppcb::firstOrCreate(['ma' => $data['ma']], $data);
        }
    }
}
