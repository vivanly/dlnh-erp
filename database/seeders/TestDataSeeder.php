<?php

namespace Database\Seeders;

use App\Models\RawMaterial;
use App\Models\Product;
use Illuminate\Database\Seeder;

class TestDataSeeder extends Seeder
{
    public function run(): void
    {
        // Create test raw materials (DLT)
        RawMaterial::create([
            'sku' => 'DLT001',
            'name' => 'Dương hoàng thảo',
            'slug' => \Illuminate\Support\Str::slug('Dương hoàng thảo-DLT001'),
            'scientific_name' => 'Panax ginseng C.A.Meyer',
            'classification' => 'DLT',
            'unit' => 'Kg',
            'origin' => 'Hàn Quốc',
        ]);
        RawMaterial::create([
            'sku' => 'DLT002',
            'name' => 'Nhân sâm Mỹ',
            'slug' => \Illuminate\Support\Str::slug('Nhân sâm Mỹ-DLT002'),
            'scientific_name' => 'Panax quinquefolius L.',
            'classification' => 'DLT',
            'unit' => 'Kg',
            'origin' => 'Mỹ',
        ]);

        // Create test products (DLSC)
        Product::create([
            'sku' => 'DLSC001',
            'name' => 'Dương hoàng thảo cắt lát',
            'slug' => \Illuminate\Support\Str::slug('Dương hoàng thảo cắt lát-DLSC001'),
            'classification' => 'DLSC',
            'unit' => 'Kg',
            'origin' => 'Hàn Quốc',
        ]);
        Product::create([
            'sku' => 'DLSC002',
            'name' => 'Nhân sâm Mỹ cắt lát',
            'slug' => \Illuminate\Support\Str::slug('Nhân sâm Mỹ cắt lát-DLSC002'),
            'classification' => 'DLSC',
            'unit' => 'Kg',
            'origin' => 'Mỹ',
        ]);

        // Create test products (VTCT)
        Product::create([
            'sku' => 'VTCT001',
            'name' => 'Vị thuốc hỗn hợp 1',
            'slug' => \Illuminate\Support\Str::slug('Vị thuốc hỗn hợp 1-VTCT001'),
            'classification' => 'VTCT',
            'unit' => 'Kg',
            'origin' => 'Nội địa',
        ]);
        Product::create([
            'sku' => 'VTCT002',
            'name' => 'Vị thuốc hỗn hợp 2',
            'slug' => \Illuminate\Support\Str::slug('Vị thuốc hỗn hợp 2-VTCT002'),
            'classification' => 'VTCT',
            'unit' => 'Kg',
            'origin' => 'Nội địa',
        ]);

        // Create test products (TPCN)
        Product::create([
            'sku' => 'TPCN001',
            'name' => 'Thực phẩm chức năng 1',
            'slug' => \Illuminate\Support\Str::slug('Thực phẩm chức năng 1-TPCN001'),
            'classification' => 'TPCN',
            'unit' => 'Chai',
            'origin' => 'Nội địa',
        ]);
        Product::create([
            'sku' => 'TPCN002',
            'name' => 'Thực phẩm chức năng 2',
            'slug' => \Illuminate\Support\Str::slug('Thực phẩm chức năng 2-TPCN002'),
            'classification' => 'TPCN',
            'unit' => 'Chai',
            'origin' => 'Nội địa',
        ]);

        // Create test PPCB
        \App\Models\Ppcb::create([
            'ma' => 'PPCB001',
            'ten_ppcb' => 'Bao bì giấy A',
        ]);
        \App\Models\Ppcb::create([
            'ma' => 'PPCB002',
            'ten_ppcb' => 'Bao bì nhựa B',
        ]);
    }
}
