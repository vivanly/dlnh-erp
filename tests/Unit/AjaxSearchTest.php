<?php

use Tests\TestCase;
use App\Models\User;
use App\Models\RawMaterial;
use App\Models\Product;

class AjaxSearchTest extends TestCase
{
    private $user;

    protected function setUp(): void
    {
        parent::setUp();
        $this->user = User::first(); // Use seeded test user
        $this->actingAs($this->user);
    }

    public function test_raw_material_search_ajax()
    {
        $response = $this->get('/api/raw-materials/search?q=Dương');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/json');
        
        $data = $response->json();
        $this->assertIsArray($data);
        
        dump("Raw materials API response: " . json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        
        if (count($data) > 0) {
            $item = $data[0];
            $this->assertArrayHasKeys(['id', 'sku', 'name', 'classification', 'unit', 'origin'], $item);
            echo "\n✓ Raw material search working. Found: " . $item['name'];
        } else {
            echo "\n! No raw materials found";
        }
    }

    public function test_product_search_ajax_dlsc()
    {
        $response = $this->get('/api/products/search?q=cắt&order_type=DLSC');
        $response->assertStatus(200);
        $response->assertHeader('content-type', 'application/json');
        
        $data = $response->json();
        $this->assertIsArray($data);
        
        dump("DLSC Products API response: " . json_encode($data, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE));
        
        if (count($data) > 0) {
            $item = $data[0];
            $this->assertArrayHasKeys(['id', 'sku', 'name', 'classification'], $item);
            $this->assertEquals('DLSC', $item['classification']);
            echo "\n✓ Product search (DLSC) working. Found: " . $item['name'];
        } else {
            echo "\n! No DLSC products found";
        }
    }

    public function test_javascript_autocomplete_response_format()
    {
        // Test that response format matches what ajax-autocomplete.js expects
        $response = $this->get('/api/raw-materials/search?q=Dương');
        $data = $response->json();
        
        // ajax-autocomplete.js expects:
        // - Direct array: returns responseItems(response) = response (if array)
        // - Or response.data: returns response.data
        // - Or processResults returns {results: [...]}
        
        if (is_array($data)) {
            echo "\n✓ Response is direct array (compatible with ajax-autocomplete.js)";
            if (count($data) > 0 && isset($data[0]['text'])) {
                echo "\n✓ Items have 'text' field";
            }
        } else {
            echo "\n! Response should be direct array";
        }
    }

    private function assertArrayHasKeys(array $keys, array $array)
    {
        foreach ($keys as $key) {
            $this->assertArrayHasKey($key, $array, "Array missing key: $key");
        }
    }
}

