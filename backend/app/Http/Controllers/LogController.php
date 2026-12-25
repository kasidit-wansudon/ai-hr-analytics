<?php

namespace App\Http\Controllers;

use App\Models\LogEntry;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class LogController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $filter = $request->validate(['kind' => ['in:'.implode(',', LogEntry::KINDS)], 'search' => ['string', 'max:100']]);
        $entries = LogEntry::query()
            ->when($filter['kind'] ?? null, fn ($q, $kind) => $q->where('action', 'like', "$kind.%"))
            ->when($filter['search'] ?? null, function ($q, $search) {
                $like = '%'.addcslashes(trim($search), '%_\\').'%';
                $q->where(fn ($q) => $q->whereLike('user_name', $like)->orWhereLike('subject_name', $like));
            })
            ->latest('id')->paginate($this->perPage($request));

        return response()->json([
            'data' => $entries->map(fn (LogEntry $e) => $e->only('id', 'action', 'details') + [
                'by' => $e->user_name, 'about' => $e->subject_name, 'at' => $e->created_at->toIso8601String(),
            ]),
            'meta' => ['current_page' => $entries->currentPage(), 'last_page' => $entries->lastPage(), 'total' => $entries->total()],
        ]);
    }
}
