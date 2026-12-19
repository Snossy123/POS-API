<?php

namespace Tests\Feature;

use Tests\TestCase;

class SettingTest extends TestCase
{
    public function test_cashier_can_read_default_sales_image_setting(): void
    {
        $this->actingAsCashier();

        $this->getJson('/api/settings')
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('settings.show_sales_product_images', true);
    }

    public function test_cashier_cannot_update_settings(): void
    {
        $this->actingAsCashier();

        $this->patchJson('/api/settings', [
            'show_sales_product_images' => false,
        ])->assertForbidden();

        $this->getJson('/api/settings')
            ->assertOk()
            ->assertJsonPath('settings.show_sales_product_images', true);
    }

    public function test_manager_can_update_sales_image_setting(): void
    {
        $this->actingAsManager();

        $this->patchJson('/api/settings', [
            'show_sales_product_images' => false,
        ])
            ->assertOk()
            ->assertJsonPath('status', 'success')
            ->assertJsonPath('settings.show_sales_product_images', false);

        $this->getJson('/api/settings')
            ->assertOk()
            ->assertJsonPath('settings.show_sales_product_images', false);
    }
}
