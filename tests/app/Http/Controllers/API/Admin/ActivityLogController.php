<?php

namespace App\Http\Controllers\API\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\ActivityLogResource;
use App\Models\ActivityLog;
use App\Services\ActivityLogger;
use Illuminate\Http\Request;
use Illuminate\Support\Arr;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Str;

class ActivityLogController extends Controller
{
    private const ACTIONS_CACHE_KEY = 'activity-logs.actions';

    public function __construct(private readonly ActivityLogger $logger)
    {
    }

    public function index(Request $request)
    {
        $validated = $request->validate([
            'search' => 'nullable|string|max:255',
            'user_id' => 'nullable|integer|exists:users,id',
            'action' => 'nullable|string|max:255',
            'from' => 'nullable|date',
            'to' => 'nullable|date',
            'per_page' => 'nullable|integer|min:1|max:100',
            'sort' => 'nullable|in:latest,oldest',
        ]);

        $query = ActivityLog::query()->with('user');

        if ($search = $validated['search'] ?? null) {
            $query->where(function ($q) use ($search) {
                $like = '%' . $search . '%';

                $q->where('message', 'like', $like)
                    ->orWhere('action', 'like', $like)
                    ->orWhere('user_name', 'like', $like)
                    ->orWhere('user_email', 'like', $like)
                    ->orWhere('subject_label', 'like', $like)
                    ->orWhere('subject_type', 'like', $like)
                    ->orWhere('subject_id', 'like', $like);
            });
        }

        if ($userId = $validated['user_id'] ?? null) {
            $query->where('user_id', $userId);
        }

        if ($action = $validated['action'] ?? null) {
            $query->where(function ($q) use ($action) {
                $q->where('action', $action)
                    ->orWhere('action', 'like', $action . '.%');
            });
        }

        if ($from = $validated['from'] ?? null) {
            $query->where('created_at', '>=', Carbon::parse($from)->startOfDay());
        }

        if ($to = $validated['to'] ?? null) {
            $query->where('created_at', '<=', Carbon::parse($to)->endOfDay());
        }

        $sort = $validated['sort'] ?? 'latest';

        $query->orderBy('created_at', $sort === 'oldest' ? 'asc' : 'desc');

        $perPage = $validated['per_page'] ?? 25;

        $logs = $query->paginate($perPage)->appends($validated);

        return ActivityLogResource::collection($logs);
    }

    public function actions()
    {
        $actions = Cache::remember(self::ACTIONS_CACHE_KEY, now()->addMinutes(5), function () {
            $collator = class_exists(\Collator::class) ? new \Collator('ro_RO') : null;

            return ActivityLog::query()
                ->select('action')
                ->whereNotNull('action')
                ->distinct()
                ->pluck('action')
                ->map(fn ($action) => trim((string) $action))
                ->filter(fn (string $action) => $action !== '')
                ->unique(fn (string $action) => Str::lower($action))
                ->sort(function (string $first, string $second) use ($collator) {
                    if ($collator) {
                        return $collator->compare($first, $second);
                    }

                    $firstLower = Str::lower($first);
                    $secondLower = Str::lower($second);

                    $comparison = $firstLower <=> $secondLower;

                    return $comparison !== 0 ? $comparison : $first <=> $second;
                })
                ->values()
                ->all();
        });

        return response()->json(['data' => $actions]);
    }

    public function store(Request $request)
    {
        $validated = $request->validate([
            'action' => 'required|string|max:255',
            'message' => 'nullable|string|max:255',
            'context' => 'nullable|array',
            'user_id' => 'nullable|integer|exists:users,id',
            'user_name' => 'nullable|string|max:255',
            'user_email' => 'nullable|email|max:255',
            'subject_type' => 'nullable|string|max:255',
            'subject_id' => 'nullable|string|max:255',
            'subject_label' => 'nullable|string|max:255',
            'performed_at' => 'nullable|date',
        ]);

        $log = $this->logger->log(
            $validated['action'],
            $validated['message'] ?? null,
            $validated['context'] ?? [],
            Arr::except($validated, ['action', 'message', 'context'])
        );

        $log->loadMissing('user');

        Cache::forget(self::ACTIONS_CACHE_KEY);

        return ActivityLogResource::make($log)->response()->setStatusCode(201);
    }

    public function destroy(ActivityLog $activityLog)
    {
        if (Auth::id() !== 1) {
            abort(403, 'Doar utilizatorul principal poate șterge loguri.');
        }

        $activityLog->delete();

        Cache::forget(self::ACTIONS_CACHE_KEY);

        return response()->json(['deleted' => true]);
    }
}
