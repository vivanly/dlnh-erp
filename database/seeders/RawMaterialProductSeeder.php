<?php

namespace Database\Seeders;

use App\Models\RawMaterial;
use App\Models\Product;
use Illuminate\Database\Seeder;
use Illuminate\Support\Str;

class RawMaterialProductSeeder extends Seeder
{
    public function run(): void
    {
        // Create raw materials
        $rawMaterials = [
            ['sku' => 'DLT001', 'name' => 'Hộp Nhân Sâm', 'unit' => 'box', 'classification' => 'DLT', 'origin' => 'Korea'],
            ['sku' => 'DLT002', 'name' => 'Hộp Đông Trùng Hạ Thảo', 'unit' => 'box', 'classification' => 'DLT', 'origin' => 'Vietnam'],
            ['sku' => 'DLT003', 'name' => 'Hộp Yến Sào', 'unit' => 'box', 'classification' => 'DLT', 'origin' => 'Vietnam'],
        ];

        foreach ($rawMaterials as $data) {
            $data['slug'] = Str::slug($data['name']);
            RawMaterial::firstOrCreate(['sku' => $data['sku']], $data);
        }

        // Create products for different types
        $products = [
            ['sku' => 'DL001', 'name' => 'Sâm Nhung Cường Thận', 'unit' => 'viên', 'classification' => 'DL'],
            ['sku' => 'DL002', 'name' => 'Hỗ Trợ Sinh Lực', 'unit' => 'hộp', 'classification' => 'DL'],
            ['sku' => 'DLSC001', 'name' => 'Cà Phê Chăm Sóc', 'unit' => 'gói', 'classification' => 'DLSC'],
            ['sku' => 'DLSC002', 'name' => 'Trà Xanh Thảo Dược', 'unit' => 'gói', 'classification' => 'DLSC'],
            ['sku' => 'VT001', 'name' => 'Vitamin C 1000mg', 'unit' => 'viên', 'classification' => 'VT'],
            ['sku' => 'VTCT001', 'name' => 'Sâm + Vitamin', 'unit' => 'viên', 'classification' => 'VTCT'],
            ['sku' => 'TPCN001', 'name' => 'Thực Phẩm Chức Năng A', 'unit' => 'hộp', 'classification' => 'TPCN'],
            ['sku' => 'TCT001', 'name' => 'Thượng Hạng Cao Cấp', 'unit' => 'set', 'classification' => 'TCT'],
        ];

        foreach ($products as $data) {
            $data['slug'] = Str::slug($data['name']);
            Product::firstOrCreate(['sku' => $data['sku']], $data);
        }
    }
}

