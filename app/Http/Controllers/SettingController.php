<?php

namespace App\Http\Controllers;

use App\Models\ShopSetting;
use App\Support\AuthUser;
use Illuminate\Http\Request;

class SettingController extends Controller
{
    public const SHOW_SALES_PRODUCT_IMAGES = 'show_sales_product_images';

    public function index()
    {
        return response()->json([
            'status' => 'success',
            'settings' => $this->payload(),
        ]);
    }

    public function update(Request $request)
    {
        if (!AuthUser::isManagerOrAbove($request->user())) {
            return response()->json([
                'status' => 'error',
                'message' => 'ليس لديك صلاحية',
            ], 403);
        }

        $data = $request->validate([
            'show_sales_product_images' => ['required', 'boolean'],
        ]);

        ShopSetting::query()->updateOrCreate(
            ['key' => self::SHOW_SALES_PRODUCT_IMAGES],
            ['value' => $data['show_sales_product_images'] ? '1' : '0'],
        );

        return response()->json([
            'status' => 'success',
            'settings' => $this->payload(),
        ]);
    }

    private function payload(): array
    {
        $raw = ShopSetting::query()
            ->where('key', self::SHOW_SALES_PRODUCT_IMAGES)
            ->value('value');

        return [
            'show_sales_product_images' => $this->toBool($raw, true),
        ];
    }

    private function toBool(mixed $value, bool $default): bool
    {
        if ($value === null) {
            return $default;
        }

        return in_array((string) $value, ['1', 'true', 'yes'], true);
    }
}
