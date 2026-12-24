<?php

namespace App\Http\Controllers;

use App\Models\Order;
use App\Models\Ppcb;
use App\Models\Product;
use App\Models\ProductionMakeupPlan;
use App\Models\ProductionMakeupPlanLine;
use App\Models\ProductionOrder;
use App\Services\SalesOrderPlanner;
use DomainException;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProductionMakeupPlanController extends Controller
{
    private function canManagePlans(): bool
    {
        $user = auth()->user();

        return $user && (
            (method_exists($user, 'isPlanningDepartment') && $user->isPlanningDepartment()) ||
            (method_exists($user, 'isITDepartment') && $user->isITDepartment())
        );
    }

    private function canApprovePlans(): bool
    {
        return auth()->user()?->canApproveProductionPlan() ?? false;
    }

    public function index(Request $request, SalesOrderPlanner $planner)
    {
        abort_unless(auth()->check(), 403);

        $orders = Order::with(['customer', 'items.product', 'items.lotAllocations.finishedBatch', 'items.lotAllocations.supplierBatch'])
            ->where('status', 'pending_planning')
            ->when($request->filled('search'), function ($query) use ($request) {
                $search = trim($request->input('search'));
                $query->where(function ($subQuery) use ($search) {
                    $subQuery->where('order_code', 'like', "%{$search}%")
                        ->orWhereHas('customer', fn ($customerQuery) => $customerQuery->where('name', 'like', "%{$search}%"))
                        ->orWhereHas('items.product', fn ($productQuery) => $productQuery
                            ->where('name', 'like', "%{$search}%")
                            ->orWhere('sku', 'like', "%{$search}%"));
                });
            })
            ->orderBy('delivery_date')
            ->get();

        $activePlanned = $planner->activeMakeupPlanQuantities();

        $shortages = collect();
        foreach ($orders as $order) {
            foreach ($order->items as $item) {
                if ($order->isMixOrder() && $item->line_type === 'DLT') {
                    continue;
                }
                $unplanned = $planner->unplannedMakeupQuantity($item, (float) ($activePlanned[$item->id] ?? 0));
                if ($unplanned <= 0.0001) {
                    continue;
                }

                $item->setAttribute('makeup_unplanned_shortage', $unplanned);
                $shortages->push([
                    'product' => $item->product,
                    'item' => $item,
                    'order' => $order,
                    'quantity' => $unplanned,
                ]);
            }
        }

        $productGroups = $shortages->groupBy(fn (array $row) => $row['product']->id)
            ->map(function ($rows) {
                $first = $rows->first();

                return [
                    'product' => $first['product'],
                    'quantity' => $rows->sum('quantity'),
                    'demands' => $rows->sortBy(fn (array $row) => $row['order']->delivery_date)->values(),
                ];
            })
            ->sortBy(fn (array $group) => $group['product']->name)
            ->values();

        $products = Product::query()->orderBy('name')->get(['id', 'name', 'sku', 'unit', 'classification', 'ppcb_id']);
        $classifications = $products->pluck('classification')->filter()->unique()->sort()->values();
        $hasUnclassifiedProducts = $products->contains(fn ($product) => blank($product->classification));
        $ppcbs = Ppcb::query()->orderBy('ten_ppcb')->get(['id', 'ma', 'ten_ppcb']);
        $plans = ProductionMakeupPlan::with(['lines.product', 'lines.ppcb', 'lines.demands.orderItem.order'])
            ->latest()
            ->limit(10)
            ->get();
        $canManagePlans = $this->canManagePlans();
        $pendingApprovalCount = ProductionMakeupPlan::where('status', 'pending_approval')->count();

        return view('production-planning.index', compact(
            'productGroups',
            'products',
            'classifications',
            'hasUnclassifiedProducts',
            'ppcbs',
            'plans',
            'canManagePlans',
            'pendingApprovalCount',
        ));
    }

    public function store(Request $request, SalesOrderPlanner $planner)
    {
        abort_unless($this->canManagePlans(), 403);

        $validated = $request->validate([
            'include_shortages' => ['nullable', 'array'],
            'include_shortages.*' => ['integer'],
            'shortage_quantities' => ['nullable', 'array'],
            'shortage_quantities.*' => ['required', 'numeric', 'gt:0'],
            'shortage_ppcbs' => ['nullable', 'array'],
            'shortage_ppcbs.*' => ['nullable', 'integer', 'exists:ppcb,id'],
            'shortage_batch_numbers' => ['nullable', 'array'],
            'shortage_batch_numbers.*' => ['nullable', 'string', 'max:255'],
            'shortage_mfg_dates' => ['nullable', 'array'],
            'shortage_mfg_dates.*' => ['nullable', 'date'],
            'shortage_exp_dates' => ['nullable', 'array'],
            'shortage_exp_dates.*' => ['nullable', 'date'],
            'extra_lines' => ['nullable', 'array'],
            'extra_lines.*.product_id' => ['required', 'exists:products,id'],
            'extra_lines.*.ppcb_id' => ['nullable', 'integer', 'exists:ppcb,id'],
            'extra_lines.*.planned_quantity' => ['required', 'numeric', 'gt:0'],
            'extra_lines.*.proposed_batch_number' => ['nullable', 'string', 'max:255'],
            'extra_lines.*.proposed_mfg_date' => ['nullable', 'date'],
            'extra_lines.*.proposed_exp_date' => ['nullable', 'date', 'after_or_equal:extra_lines.*.proposed_mfg_date'],
            'search' => ['nullable', 'string', 'max:255'],
        ]);

        $selectedProductIds = array_values(array_unique(array_map('intval', $validated['include_shortages'] ?? [])));
        $shortageQuantities = $validated['shortage_quantities'] ?? [];
        $shortagePpcbs = $validated['shortage_ppcbs'] ?? [];
        $shortageBatchNumbers = $validated['shortage_batch_numbers'] ?? [];
        $shortageMfgDates = $validated['shortage_mfg_dates'] ?? [];
        $shortageExpDates = $validated['shortage_exp_dates'] ?? [];
        $extraLines = array_values($validated['extra_lines'] ?? []);
        $search = trim($validated['search'] ?? '');

        try {
            DB::transaction(function () use ($selectedProductIds, $shortageQuantities, $shortagePpcbs, $shortageBatchNumbers, $shortageMfgDates, $shortageExpDates, $extraLines, $planner, $search) {
                $openOrders = Order::with(['items.product', 'items.lotAllocations.finishedBatch', 'items.lotAllocations.supplierBatch'])
                    ->where('status', 'pending_planning')
                    ->when($search !== '', function ($query) use ($search) {
                        $query->where(function ($subQuery) use ($search) {
                            $subQuery->where('order_code', 'like', "%{$search}%")
                                ->orWhereHas('customer', fn ($customerQuery) => $customerQuery->where('name', 'like', "%{$search}%"))
                                ->orWhereHas('items.product', fn ($productQuery) => $productQuery
                                    ->where('name', 'like', "%{$search}%")
                                    ->orWhere('sku', 'like', "%{$search}%"));
                        });
                    })
                    ->orderBy('delivery_date')
                    ->lockForUpdate()
                    ->get();
                $activePlanned = $planner->activeMakeupPlanQuantities();

                $demandByProduct = [];
                foreach ($openOrders as $order) {
                    foreach ($order->items as $item) {
                        if ($order->isMixOrder() && $item->line_type === 'DLT') {
                            continue;
                        }
                        $unplanned = $planner->unplannedMakeupQuantity($item, (float) ($activePlanned[$item->id] ?? 0));
                        if ($unplanned > 0.0001) {
                            $demandByProduct[$item->product_id][] = [
                                'item' => $item,
                                'order' => $order,
                                'quantity' => $unplanned,
                            ];
                        }
                    }
                }

                foreach ($selectedProductIds as $productId) {
                    if (empty($demandByProduct[$productId])) {
                        throw new DomainException('Một sản phẩm được chọn không còn nhu cầu thiếu chưa có kế hoạch. Hãy tải lại trang.');
                    }
                    if (! isset($shortageQuantities[$productId]) || (float) $shortageQuantities[$productId] <= 0) {
                        throw new DomainException('Nhập sản lượng lớn hơn 0 cho từng sản phẩm được chọn.');
                    }
                }

                $extraProductIds = array_map(fn (array $line) => (int) $line['product_id'], $extraLines);
                $allProductIds = array_merge($selectedProductIds, $extraProductIds);
                if ($allProductIds === []) {
                    throw new DomainException('Chọn ít nhất một sản phẩm thiếu hoặc thêm sản phẩm vào kế hoạch.');
                }
                if (count($allProductIds) !== count(array_unique($allProductIds))) {
                    throw new DomainException('Mỗi sản phẩm chỉ được xuất hiện một lần. Tăng sản lượng ở dòng thiếu nếu cần sản xuất thêm.');
                }
                foreach ($selectedProductIds as $productId) {
                    $mfgDate = $shortageMfgDates[$productId] ?? null;
                    $expDate = $shortageExpDates[$productId] ?? null;
                    if ($mfgDate && $expDate && strtotime($expDate) < strtotime($mfgDate)) {
                        throw new DomainException('Hạn sử dụng lô dự kiến không được trước ngày sản xuất.');
                    }
                }
                foreach ($extraLines as $extraLine) {
                    $mfgDate = $extraLine['proposed_mfg_date'] ?? null;
                    $expDate = $extraLine['proposed_exp_date'] ?? null;
                    if ($mfgDate && $expDate && strtotime($expDate) < strtotime($mfgDate)) {
                        throw new DomainException('Hạn sử dụng lô dự kiến không được trước ngày sản xuất.');
                    }
                }

                $plan = ProductionMakeupPlan::create([
                    'plan_code' => 'MPB-TMP-'.Str::random(12),
                    'status' => 'pending_approval',
                    'created_by' => auth()->id(),
                ]);
                $plan->update(['plan_code' => 'MPB-'.now()->format('Ymd').'-'.$plan->id]);

                foreach ($selectedProductIds as $productId) {
                    $product = Product::findOrFail($productId);
                    $line = $plan->lines()->create([
                        'product_id' => $productId,
                        'ppcb_id' => $shortagePpcbs[$productId] ?? $product->ppcb_id,
                        'planned_quantity' => round((float) $shortageQuantities[$productId], 4),
                        'unit' => $product->unit,
                        'proposed_batch_number' => isset($shortageBatchNumbers[$productId]) ? trim((string) $shortageBatchNumbers[$productId]) ?: null : null,
                        'proposed_mfg_date' => $shortageMfgDates[$productId] ?? null,
                        'proposed_exp_date' => $shortageExpDates[$productId] ?? null,
                    ]);
                    $this->linkDemand($line, $demandByProduct[$productId]);
                }

                foreach ($extraLines as $extraLine) {
                    $product = Product::findOrFail((int) $extraLine['product_id']);
                    $plan->lines()->create([
                        'product_id' => $product->id,
                        'ppcb_id' => $extraLine['ppcb_id'] ?? $product->ppcb_id,
                        'planned_quantity' => round((float) $extraLine['planned_quantity'], 4),
                        'unit' => $product->unit,
                        'proposed_batch_number' => isset($extraLine['proposed_batch_number']) ? trim((string) $extraLine['proposed_batch_number']) ?: null : null,
                        'proposed_mfg_date' => $extraLine['proposed_mfg_date'] ?? null,
                        'proposed_exp_date' => $extraLine['proposed_exp_date'] ?? null,
                    ]);
                }
            });
        } catch (DomainException $exception) {
            return back()->withInput()->with('error', $exception->getMessage());
        }

        return redirect()->route('production-planning.index')->with('success', 'Đã tạo kế hoạch sản xuất bù và đánh dấu lượng thiếu được đưa vào kế hoạch.');
    }

    private function linkDemand(ProductionMakeupPlanLine $line, array $demands): void
    {
        $remaining = (float) $line->planned_quantity;
        usort($demands, fn (array $left, array $right) => strcmp(
            (string) $left['order']->delivery_date,
            (string) $right['order']->delivery_date,
        ) ?: ($left['order']->id <=> $right['order']->id));

        foreach ($demands as $demand) {
            if ($remaining <= 0.0001) {
                break;
            }

            $plannedQuantity = min($remaining, (float) $demand['quantity']);
            if ($plannedQuantity <= 0.0001) {
                continue;
            }
            $line->demands()->create([
                'order_item_id' => $demand['item']->id,
                'planned_quantity' => $plannedQuantity,
            ]);
            $remaining -= $plannedQuantity;
        }
    }

    public function approvals()
    {
        abort_unless(auth()->check(), 403);

        $plans = ProductionMakeupPlan::with(['lines.product', 'lines.ppcb', 'lines.demands.orderItem.order.customer', 'creator'])
            ->where('status', 'pending_approval')
            ->oldest()
            ->paginate(20);

        return view('production-makeup-plans.approvals', [
            'plans' => $plans,
            'canApprovePlans' => $this->canApprovePlans(),
        ]);
    }

    public function approve(ProductionMakeupPlan $plan)
    {
        abort_unless($this->canApprovePlans(), 403);

        try {
            DB::transaction(function () use ($plan) {
                $lockedPlan = ProductionMakeupPlan::with('lines.product')
                    ->whereKey($plan->id)
                    ->lockForUpdate()
                    ->firstOrFail();
                if ($lockedPlan->status !== 'pending_approval' || $lockedPlan->lines->isEmpty()) {
                    throw new DomainException('Kế hoạch sản xuất bù không còn chờ duyệt hoặc không có sản phẩm.');
                }

                foreach ($lockedPlan->lines as $line) {
                    ProductionOrder::create([
                        'production_code' => 'MO-MPB-'.$lockedPlan->id.'-'.$line->id,
                        'production_makeup_plan_line_id' => $line->id,
                        'product_id' => $line->product_id,
                        'planned_quantity' => $line->planned_quantity,
                        'unit' => $line->unit,
                        'yield_rate' => 1,
                        'status' => 'released',
                        'created_by' => $lockedPlan->created_by,
                        'provisional_batch_number' => $line->proposed_batch_number ?: null,
                    ]);
                }

                $lockedPlan->update([
                    'status' => 'approved',
                    'approved_by' => auth()->id(),
                    'approved_at' => now(),
                    'rejection_reason' => null,
                ]);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã duyệt kế hoạch bù và tạo lệnh sản xuất.');
    }

    public function reject(Request $request, ProductionMakeupPlan $plan)
    {
        abort_unless($this->canApprovePlans(), 403);
        $validated = $request->validate(['reason' => ['required', 'string', 'max:1000']]);

        try {
            DB::transaction(function () use ($plan, $validated) {
                $lockedPlan = ProductionMakeupPlan::whereKey($plan->id)->lockForUpdate()->firstOrFail();
                if ($lockedPlan->status !== 'pending_approval') {
                    throw new DomainException('Kế hoạch sản xuất bù không còn chờ duyệt.');
                }
                $lockedPlan->update([
                    'status' => 'rejected',
                    'rejection_reason' => trim($validated['reason']),
                ]);
            });
        } catch (DomainException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('success', 'Đã trả kế hoạch sản xuất bù cho Kế hoạch chỉnh sửa.');
    }
}
