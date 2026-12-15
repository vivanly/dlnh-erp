<?php

namespace App\Http\Controllers;

use App\Models\SupplierBatch;
use App\Models\SupplierBatchEvent;
use App\Models\GoodsReceiptItem;
use App\Services\InventoryLedger;
use DomainException;
use App\Services\SupplierBatchAvailability;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

class SupplierBatchController extends Controller
{
    public function updateReceiptDetails(Request $request, SupplierBatch $supplierBatch)
    {
        $user = auth()->user();
        if (!$user->isWarehouseDepartment() && !$user->isWarehouseManager() && !$user->isITDepartment()) {
            abort(403, 'Chỉ bộ phận Kho mới có quyền nhập thông tin lô và tải COA.');
        }
        if ($supplierBatch->status === 'rejected') {
            return back()->with('error', 'Lô đã bị QC kết luận không đạt và lập đơn trả; không thể kích hoạt lại.');
        }

        $data = $request->validate([
            'batch_number' => 'required|string|max:255',
            'mfg_date'     => 'required|date',
            'exp_date'     => 'required|date|after_or_equal:mfg_date',
            'coa_file'     => 'nullable|mimes:pdf|max:10240', // File PDF tối đa 10MB
        ]);

        $path = $supplierBatch->coa_file;
        if ($request->hasFile('coa_file')) {
            $path = $request->file('coa_file')->store('coas', 'local');
        }

        if (!$path) {
            return back()->withInput()->with('error', 'Kho cần tải COA PDF lên trước khi chuyển lô cho QC kiểm nghiệm.');
        }

        try {
            DB::transaction(function () use ($supplierBatch, $data, $path, $user) {
                $batch = SupplierBatch::whereKey($supplierBatch->id)->lockForUpdate()->firstOrFail();
                if ($batch->status !== 'pending_qa') {
                    throw new DomainException('Chỉ được cập nhật hồ sơ lô đang chờ QA/QC.');
                }

                $before = [
                    'batch_number' => $batch->batch_number,
                    'mfg_date' => $batch->mfg_date?->toDateString(),
                    'exp_date' => $batch->exp_date?->toDateString(),
                    'coa_file' => $batch->coa_file,
                ];
                $batch->update([
                    'batch_number' => trim($data['batch_number']),
                    'mfg_date' => $data['mfg_date'],
                    'exp_date' => $data['exp_date'],
                    'coa_file' => $path,
                    'warehouse_recorded_by' => $user->id,
                    'warehouse_recorded_at' => now(),
                    'coa_review_status' => 'pending',
                    'coa_review_notes' => null,
                    'coa_reviewed_by' => null,
                    'coa_reviewed_at' => null,
                    'qc_result' => null,
                    'qc_report_number' => null,
                    'qc_date' => null,
                    'qc_report_file' => null,
                    'qc_note' => null,
                    'qc_recorded_by' => null,
                    'qc_recorded_at' => null,
                ]);
                SupplierBatchEvent::create([
                    'supplier_batch_id' => $batch->id,
                    'user_id' => $user->id,
                    'event_type' => 'warehouse_recorded',
                    'details' => [
                        'before' => $before,
                        'after' => [
                            'batch_number' => $batch->batch_number,
                            'mfg_date' => $batch->mfg_date?->toDateString(),
                            'exp_date' => $batch->exp_date?->toDateString(),
                            'coa_file' => $path,
                        ],
                    ],
                ]);
            });
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Kho đã ghi nhận thông tin lô và COA. Lô đang chờ QC kiểm nghiệm.');
    }

    public function reviewCoa(Request $request, SupplierBatch $supplierBatch)
    {
        $user = auth()->user();
        abort_unless($user->isQADepartment() || $user->isITDepartment(), 403, 'Chỉ QA mới được thẩm tra COA.');

        $data = $request->validate([
            'decision' => 'required|in:verified,correction_required',
            'notes' => 'nullable|string|max:2000',
        ]);
        if ($data['decision'] === 'correction_required' && empty(trim($data['notes'] ?? ''))) {
            return back()->withErrors(['notes' => 'Cần ghi rõ nội dung yêu cầu Kho điều chỉnh.'])->withInput();
        }

        try {
            DB::transaction(function () use ($supplierBatch, $data, $user) {
                $batch = SupplierBatch::whereKey($supplierBatch->id)->lockForUpdate()->firstOrFail();
                if ($batch->status !== 'pending_qa'
                    || !$batch->warehouse_recorded_at
                    || !$batch->coa_file
                    || !$batch->mfg_date
                    || !$batch->exp_date
                    || $batch->qc_result !== 'passed'
                    || !$batch->qc_report_file) {
                    throw new DomainException('QA chỉ đối soát COA sau khi Kho hoàn tất hồ sơ và QC xác nhận đạt.');
                }

                $batch->update([
                    'coa_review_status' => $data['decision'],
                    'coa_review_notes' => $data['notes'] ?? null,
                    'coa_reviewed_by' => $user->id,
                    'coa_reviewed_at' => now(),
                    'status' => $data['decision'] === 'verified' ? 'active' : 'pending_qa',
                ]);
                SupplierBatchEvent::create([
                    'supplier_batch_id' => $batch->id,
                    'user_id' => $user->id,
                    'event_type' => 'qa_' . $data['decision'],
                    'details' => ['notes' => $data['notes'] ?? null],
                ]);
                $this->syncGoodsReceiptQcStatus($batch);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', $data['decision'] === 'verified'
            ? 'QA đã đối soát COA và ban hành lô nhà cung cấp.'
            : 'QA đã yêu cầu Kho điều chỉnh hồ sơ. Sau khi cập nhật, lô phải được QC kiểm nghiệm lại.');
    }

    public function recordQcResult(Request $request, SupplierBatch $supplierBatch)
    {
        $user = auth()->user();
        abort_unless($user->isQCDepartment() || $user->isITDepartment(), 403, 'Chỉ QC mới được ghi nhận kết quả kiểm nghiệm.');
        $data = $request->validate([
            'qc_result' => 'required|in:passed,failed',
            'qc_report_number' => 'required|string|max:255',
            'qc_date' => 'required|date',
            'qc_report_file' => 'required|file|mimes:pdf,jpg,jpeg,png|max:10240',
            'qc_note' => 'nullable|string|max:2000',
        ]);
        if ($data['qc_result'] === 'failed' && empty(trim($data['qc_note'] ?? ''))) {
            return back()->withErrors(['qc_note' => 'Cần ghi rõ lý do QC xác định không đạt.'])->withInput();
        }

        $reportPath = $request->file('qc_report_file')->store('supplier-batch-qc-reports', 'local');
        if (!$reportPath) {
            throw new \RuntimeException('Không lưu được phiếu kiểm nghiệm QC.');
        }

        try {
            DB::transaction(function () use ($supplierBatch, $data, $reportPath, $user) {
                $batch = SupplierBatch::with('goodsReceiptItem.goodsReceipt')
                    ->whereKey($supplierBatch->id)
                    ->lockForUpdate()
                    ->firstOrFail();
                if ($batch->status !== 'pending_qa'
                    || !$batch->warehouse_recorded_at
                    || !$batch->coa_file
                    || !$batch->mfg_date
                    || !$batch->exp_date) {
                    throw new DomainException('QC chỉ kiểm nghiệm lô sau khi Kho đã ghi nhận đầy đủ thông tin và COA.');
                }
                $batch->update([
                    'qc_result' => $data['qc_result'],
                    'qc_report_number' => trim($data['qc_report_number']),
                    'qc_date' => $data['qc_date'],
                    'qc_report_file' => $reportPath,
                    'qc_note' => $data['qc_note'] ?? null,
                    'qc_recorded_by' => $user->id,
                    'qc_recorded_at' => now(),
                    'status' => $data['qc_result'] === 'failed' ? 'rejected' : 'pending_qa',
                ]);
                SupplierBatchEvent::create([
                    'supplier_batch_id' => $batch->id,
                    'user_id' => $user->id,
                    'event_type' => 'qc_' . $data['qc_result'],
                    'details' => [
                        'report_number' => trim($data['qc_report_number']),
                        'qc_date' => $data['qc_date'],
                        'report_file' => $reportPath,
                        'notes' => $data['qc_note'] ?? null,
                    ],
                ]);
                $this->syncGoodsReceiptQcStatus($batch);
            });
        } catch (DomainException $exception) {
            Storage::disk('local')->delete($reportPath);
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', $data['qc_result'] === 'passed'
            ? 'QC ghi nhận kết quả đạt. Hồ sơ chuyển QA đối soát COA và ban hành lô.'
            : 'QC ghi nhận kết quả không đạt. Lô bị chặn, chờ xử lý trả nhà cung cấp.');
    }

    private function syncGoodsReceiptQcStatus(SupplierBatch $supplierBatch): void
    {
        $receipt = $supplierBatch->goodsReceiptItem?->goodsReceipt;
        if (!$receipt) {
            return;
        }

        $batches = SupplierBatch::query()
            ->whereHas('goodsReceiptItem', fn ($query) => $query->where('goods_receipt_id', $receipt->id))
            ->get(['status']);
        $hasPending = $batches->contains(fn ($batch) => $batch->status === 'pending_qa');
        $passedCount = $batches->where('status', 'active')->count();
        $rejectedCount = $batches->where('status', 'rejected')->count();
        $hasImmediateReturn = GoodsReceiptItem::query()
            ->where('goods_receipt_id', $receipt->id)
            ->where('returned_quantity', '>', 0)
            ->exists();

        $status = match (true) {
            $hasPending => 'pending',
            $passedCount > 0 && ($rejectedCount > 0 || $hasImmediateReturn) => 'partially_passed',
            $passedCount > 0 => 'passed',
            default => 'failed',
        };
        $receipt->update(['qc_status' => $status]);
    }

    public function index(Request $request, SupplierBatchAvailability $availability)
    {
        $user = auth()->user();
        abort_unless($user, 403);

        // Lọc các lô kèm thông tin sản phẩm, phiếu nhập và nhà cung cấp
        $query = SupplierBatch::with(['product', 'goodsReceiptItem.goodsReceipt.purchaseOrder.supplier']);

        // Bộ lọc tìm kiếm theo số lô hoặc tên sản phẩm
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('batch_number', 'like', "%{$search}%")
                ->orWhereHas('product', function($sub) use ($search) {
                    $sub->where('name', 'like', "%{$search}%");
                });
            });
        }

        // Bộ lọc trạng thái COA (chưa có hoặc đã có)
        if ($request->filled('status')) {
            if ($request->status == 'missing') {
                $query->whereNull('coa_file');
            } elseif ($request->status == 'uploaded') {
                $query->whereNotNull('coa_file');
            }
        }

        $batches = $query->with(['events.user'])->latest()->paginate($this->perPage($request))->withQueryString();
        $availability->addTo($batches->getCollection());

        $canManageBatches = $user && ($user->isQCDepartment() || $user->isITDepartment());

        return view('qa.batches.index', compact('batches', 'canManageBatches'));
    }

    public function coasIndex(Request $request, SupplierBatchAvailability $availability)
    {
        $user = auth()->user();
        abort_unless($user, 403);

        // Lọc các lô kèm thông tin sản phẩm, phiếu nhập và nhà cung cấp cho trang COA riêng biệt
        $query = SupplierBatch::with(['product', 'goodsReceiptItem.goodsReceipt.purchaseOrder.supplier']);

        // Bộ lọc tìm kiếm theo số lô hoặc tên sản phẩm
        if ($request->filled('search')) {
            $search = $request->search;
            $query->where(function($q) use ($search) {
                $q->where('batch_number', 'like', "%{$search}%")
                  ->orWhereHas('product', function($sub) use ($search) {
                      $sub->where('name', 'like', "%{$search}%");
                  });
            });
        }

        // Bộ lọc trạng thái COA (chưa có hoặc đã có)
        if ($request->filled('status')) {
            if ($request->status == 'missing') {
                $query->whereNull('coa_file');
            } elseif ($request->status == 'uploaded') {
                $query->whereNotNull('coa_file');
            }
        }

        $batches = $query->latest()->paginate($this->perPage($request))->withQueryString();
        $availability->addTo($batches->getCollection());

        $canManageCoas = $user && ($user->isQADepartment() || $user->isWarehouseDepartment() || $user->isITDepartment());

        return view('qa.coas.index', compact('batches', 'canManageCoas'));
    }
    /**
     * Tìm kiếm lô nhà cung cấp phục vụ cho Select2 Ajax.
     */
    public function searchAjax(Request $request)
    {
        $search = $request->input('q');

        $batches = SupplierBatch::with('product')
            ->where('status', 'active') // Chỉ lấy các lô đã active (đã được QA duyệt)
            ->where('current_quantity', '>', 0) // Chỉ lấy các lô còn tồn kho
            ->when($search, function ($query, $search) {
                $query->where(function ($q) use ($search) {
                    $q->where('batch_number', 'like', "%{$search}%")
                      ->orWhereHas('product', function ($subQ) use ($search) {
                          $subQ->where('name', 'like', "%{$search}%");
                      });
                });
            })
            ->limit(20)
            ->get();

        // Trả về dữ liệu chuẩn cấu trúc JSON cho Select2
        return response()->json($batches->map(function ($batch) {
            $productName = $batch->product->name ?? 'Không rõ sản phẩm';
            $stockQty = $batch->current_quantity; // Lấy số lượng tồn kho
            
            return [
                'id'   => $batch->id,
                'text' => "{$batch->batch_number} - {$productName} (Tồn: {$stockQty})"
            ];
        }));
    }
}