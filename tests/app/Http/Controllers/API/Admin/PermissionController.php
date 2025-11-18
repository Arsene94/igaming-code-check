<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use App\Models\Permission;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Collection;

class PermissionController extends Controller
{
    public function index()
    {
        return Permission::query()->orderBy('group')->orderBy('name')->get();
    }

    public function grouped(): JsonResponse
    {
        $grouped = Permission::query()
            ->orderBy('group')
            ->orderBy('name')
            ->get()
            ->groupBy('group')
            ->map(fn (Collection $permissions, string $group) => [
                'group' => $group,
                'permissions' => $permissions
                    ->map->only(['id', 'name', 'group'])
                    ->values(),
            ])
            ->values();

        return response()->json($grouped);
    }
}
