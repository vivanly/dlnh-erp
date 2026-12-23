<?php

namespace Tests\Feature;

use App\Models\Customer;
use App\Models\Product;
use App\Models\RawMaterial;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MixOrderAutocompleteTest extends TestCase
{
    use RefreshDatabase;

    private User $user;
    private RawMaterial $rawMaterial;
    private Product $product;

    protected function setUp(): void
    {
        parent::setUp();

        $this->user = User::create([
            'name' => 'Test User',
            'email' => 'user@test.com',
            'password' => bcrypt('password'),
        ]);

        $this->rawMaterial = RawMaterial::create([
            'name' => 'Test Raw Material',
            'slug' => 'test-raw-material',
            'sku' => 'RM-001',
            'unit' => 'kg',
            'classification' => 'DLT',
        ]);

        $this->product = Product::create([
            'name' => 'Test Product',
            'slug' => 'test-product',
            'sku' => 'PRD-001',
            'unit' => 'box',
            'classification' => 'DLSC',
        ]);
    }

    /**
     * Test that DLT line_type uses raw-materials API
     */
    public function test_mix_order_dlt_line_type_uses_raw_materials_api()
    {
        $this->actingAs($this->user)
            ->get(route('api.raw-materials.search', ['q' => 'RM-', 'order_type' => 'DLT']))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonFragment(['sku' => 'RM-001']);
    }

    /**
     * Test that DLSC line_type uses products API with correct order_type parameter
     */
    public function test_mix_order_dlsc_line_type_uses_products_api()
    {
        $this->actingAs($this->user)
            ->get(route('api.products.search', ['q' => 'PRD-', 'order_type' => 'DLSC']))
            ->assertOk()
            ->assertJsonCount(1)
            ->assertJsonFragment(['sku' => 'PRD-001', 'classification' => 'DLSC']);
    }

    /**
     * Test that products API validates order_type
     */
    public function test_product_api_rejects_invalid_order_type()
    {
        $this->actingAs($this->user)
            ->get(route('api.products.search', ['q' => '', 'order_type' => 'INVALID_TYPE']))
            ->assertStatus(422);
    }

    /**
     * Test that products API accepts MIX order_type gracefully (edge case when line_type not yet selected)
     */
    public function test_product_api_accepts_mix_order_type_returns_empty()
    {
        $this->actingAs($this->user)
            ->get(route('api.products.search', ['q' => '', 'order_type' => 'MIX']))
            ->assertOk()
            ->assertJson([]);
    }

    /**
     * Test that raw materials API works independently
     */
    public function test_raw_materials_api_returns_dlt_items()
    {
        $this->actingAs($this->user)
            ->get(route('api.raw-materials.search', ['q' => '', 'order_type' => 'DLT']))
            ->assertOk()
            ->assertJsonStructure(['*' => ['id', 'name', 'sku', 'unit', 'classification']]);
    }
}
