<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\File;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

class MenuGuide
{
    public function forRequest(Request $request): ?array
    {
        $routeName = $request->route()?->getName();
        if (! $routeName) {
            return null;
        }

        foreach (config('menu-guides') as $guide) {
            if (! Str::is($guide['routes'], $routeName)) {
                continue;
            }

            if ($routeName === 'purchase-orders.index' && $request->query('status') === 'pending') {
                $guide['title'] = 'Duyệt đơn mua';
                $guide['sections'] = ['4.2'];
            }
            if ($routeName === 'qc.material-lots.index') {
                $guide['title'] = $request->query('type', 'raw_material') === 'raw_material'
                    ? 'Kiểm tra dược liệu thô (cảm quan, kiểm nghiệm nếu cần)'
                    : 'Kiểm tra nguyên liệu, phụ liệu, tá dược và bao bì';
            }
            $path = base_path('docs/user-guide.md');
            if (! File::isFile($path)) {
                Log::error('Không tìm thấy tài liệu hướng dẫn menu.', ['path' => $path]);

                return ['title' => $guide['title'], 'html' => null];
            }

            $source = File::get($path);
            $sections = [];
            foreach ($guide['sections'] as $number) {
                $pattern = '/^### '.preg_quote($number, '/').'\.[ \t]+[^\r\n]*\R.*?(?=^#{1,3}[ \t]|\z)/msu';
                if (! preg_match($pattern, $source, $matches)) {
                    Log::error('Không tìm thấy mục hướng dẫn menu.', ['section' => $number, 'route' => $routeName]);

                    return ['title' => $guide['title'], 'html' => null];
                }
                $sections[] = $matches[0];
            }

            return ['title' => $guide['title'], 'html' => Str::markdown(implode("\n\n", $sections))];
        }

        return null;
    }
}
