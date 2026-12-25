<div class="grid grid-cols-2 gap-1 text-[9px]">
    <label>Số lượng trả<input type="number" name="items[{{ $sourceKey }}][quantity]" min="0" max="{{ $maxQuantity }}" step="0.0001" value="0" class="mt-0.5 w-full border-slate-300 px-1 py-1 text-right font-mono text-[10px]"></label>
    <label>Loại trả
        <select name="items[{{ $sourceKey }}][return_type]" class="mt-0.5 w-full border-slate-300 px-1 py-1 text-[10px]">
            <option value="">-- Chọn --</option>
            <option value="quality_defect">Lỗi chất lượng</option>
            <option value="damaged">Hư hỏng</option>
            <option value="wrong_item">Giao sai hàng</option>
            <option value="excess">Giao thừa</option>
            <option value="customer_request">Khách đổi/trả</option>
            <option value="other">Khác</option>
        </select>
    </label>
</div>
<label class="mt-1 block text-[9px]">Lý do<textarea name="items[{{ $sourceKey }}][reason]" rows="2" maxlength="1000" class="mt-0.5 w-full border-slate-300 px-1 py-1 text-[10px]"></textarea></label>
