<?php

namespace App\Http\Requests;

use App\Models\Order;
use App\Models\Product;
use App\Models\RawMaterial;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

class StoreOrderRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() && $this->user()->canSubmitOrders();
    }

    public function rules(): array
    {
        $orderType = $this->input('order_type');
        $isMixOrder = $orderType === 'MIX';

        $baseRules = [
            'order_code' => [
                'required',
                'string',
                $isMixOrder
                    ? 'regex:/^MIX[0-9]{6,}$/'
                    : 'regex:/^(DLVTCT|DLVT|DLT|DLSC|VTCT|TPCN|DL|VT|TCT)[0-9]{6,}$/',
                'unique:orders,order_code'
            ],
            'customer_id' => [
                'required',
                'exists:customers,id',
                function ($attribute, $value, $fail) {
                    $customer = \App\Models\Customer::find($value);
                    if (!$customer || !$customer->is_active) {
                        $fail('Không thể tạo đơn mới cho khách hàng đang không hoạt động.');
                    }
                },
            ],
            'order_type' => 'required|in:'.implode(',', Order::TYPE_CODES),
            'sales_approver_id' => 'required|integer|exists:users,id',
            'order_date' => 'required|date',
            'delivery_date' => 'required|date',
            'province_city' => 'required|string',
            'contact_person' => 'nullable|string|max:255',
            'notes' => 'nullable|string',
        ];

        if ($isMixOrder) {
            return array_merge($baseRules, [
                'items' => 'required|array|min:1',
                'items.*.line_type' => 'required|in:DLT,DLSC,VTCT,TPCN',
                'items.*.item_id' => 'required|integer',
                'items.*.quantity' => 'required|numeric|min:0.01',
                'items.*.packaging_spec' => 'nullable|string|max:255',
                'items.*.finished_quantity' => 'nullable|numeric|min:0',
                'items.*.ppcb_id' => [
                    'nullable',
                    function ($attribute, $value, $fail) {
                        // Extract line_type from attribute path like items.0.ppcb_id
                        preg_match('/items\.(\d+)\.ppcb_id/', $attribute, $matches);
                        if (isset($matches[1])) {
                            $index = $matches[1];
                            $lineType = $this->input("items.{$index}.line_type");
                            if ($lineType === 'DLT' && $value !== null) {
                                $fail('Dòng DLT không được có PPCB.');
                            }
                        }
                    },
                    'exists:ppcb,id',
                ],
                'items.*.require_label_printing' => 'nullable|boolean',
                'items.*.notes' => 'nullable|string|max:500',
            ]);
        }

        // Non-MIX orders
        $isRawMaterialOrder = $orderType === 'DLT';

        return array_merge($baseRules, [
            'require_label_printing' => 'nullable|boolean',
            'items' => 'required|array|min:1',
            'items.*.item_id' => [
                'required',
                'integer',
                $isRawMaterialOrder ? 'exists:raw_materials,id' : 'exists:products,id'
            ],
            'items.*.quantity' => 'required|numeric|min:0.01',
            'items.*.packaging_spec' => 'nullable|string|max:255',
            'items.*.finished_quantity' => 'nullable|numeric|min:0',
            'items.*.ppcb_id' => 'nullable|exists:ppcb,id',
            'items.*.notes' => 'nullable|string|max:500',
        ]);
    }

    public function messages(): array
    {
        return [
            'items.required' => 'Phải có ít nhất một dòng sản phẩm.',
            'items.min' => 'Phải có ít nhất một dòng sản phẩm.',
            'items.*.line_type.required' => 'Phải chọn loại hàng cho dòng này.',
            'items.*.line_type.in' => 'Loại hàng không hợp lệ.',
            'items.*.item_id.required' => 'Phải chọn sản phẩm/nguyên liệu.',
            'items.*.quantity.required' => 'Phải nhập số lượng.',
            'items.*.quantity.min' => 'Số lượng phải lớn hơn 0.',
        ];
    }
}
