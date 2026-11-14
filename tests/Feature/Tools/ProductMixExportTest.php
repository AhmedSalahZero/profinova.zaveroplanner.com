<?php

namespace Tests\Feature\Tools;

use Tests\Concerns\BuildsCompany;
use Tests\TestCase;

// ══════════════════════════════════════════════════════════════════
//  FinVero NBFS — Best Product Mix: the Excel download
//  Location: tests/Feature/Tools/ProductMixExportTest.php
//  (The calculation itself is proven in StandaloneToolsTest.)
// ══════════════════════════════════════════════════════════════════
class ProductMixExportTest extends TestCase
{
    use BuildsCompany;

    private function body(array $products): array
    {
        return [
            'target' => 1000000, 'strategy' => 'score', 'discount_rate' => 0,
            'liquidity_bands' => [['max_tenor' => 12, 'multiplier' => 1], ['max_tenor' => 999, 'multiplier' => 0.8]],
            'products' => $products,
        ];
    }

    private function leasing(): array
    {
        return ['key' => 'leasing', 'enabled' => true, 'installment_interval' => 'monthly', 'yield_pct' => 23, 'avg_tenor_months' => 24,
                'ecl_pct' => 1, 'funding_cost_pct' => 20, 'funding_ratio_pct' => 80];
    }

    public function test_the_result_can_be_downloaded_as_an_excel_file(): void
    {
        $response = $this->actingAs($this->makeUser('analyst'))->post('/product-mix/export', $this->body([$this->leasing()]));

        $response->assertOk();
        $this->assertStringContainsString('spreadsheet', (string) $response->headers->get('content-type'));
    }

    public function test_nothing_is_downloaded_when_the_mix_cannot_be_calculated(): void
    {
        $off      = array_merge($this->leasing(), ['enabled' => false]);
        $response = $this->actingAs($this->makeUser('analyst'))->postJson('/product-mix/export', $this->body([$off]));

        $this->assertSame(422, $response->getStatusCode());
    }

    public function test_the_download_needs_a_signed_in_user(): void
    {
        $this->post('/product-mix/export', $this->body([$this->leasing()]))->assertRedirect(route('login'));
    }
}
