<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class LabelPermissionController extends Controller
{
    private function ensureItAccess(): void
    {
        $user = auth()->user();
        abort_unless(
            $user && ($user->isITDepartment() || ($user->isExecutiveBoardMember() && request()->isMethodSafe())),
            403
        );
    }

    public function index()
    {
        $users = User::with('department')->orderBy('name')->get();
        $canManagePermissions = auth()->user()?->isITDepartment() ?? false;

        return view('permissions.label-printing', compact('users', 'canManagePermissions'));
    }

    public function update(Request $request)
    {
        $this->ensureItAccess();
        $validated = $request->validate([
            'permissions' => ['nullable', 'array'],
            'permissions.*' => ['nullable', 'boolean'],
        ]);
        $permissions = $validated['permissions'] ?? [];

        DB::transaction(function () use ($permissions) {
            User::query()->select(['id', 'can_print_labels'])->lockForUpdate()->get()->each(function (User $user) use ($permissions) {
                $user->can_print_labels = $user->isITDepartment() || (bool) ($permissions[$user->id] ?? false);
                $user->save();
            });
        });

        return redirect()->route('permissions.label-printing.index')->with('success', 'Đã lưu quyền in nhãn.');
    }
}
