<?php

namespace App\Http\Controllers;

use App\Explain\RuleExplainer;
use App\Models\Notice;
use App\Webhooks\NoticeStatus;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class NoticeApiController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $filters = $request->validate(['status' => ['sometimes', Rule::enum(NoticeStatus::class)]]);

        $notices = Notice::with('source')
            ->when($filters['status'] ?? null, fn ($query, $status) => $query->where('status', $status))
            ->latest('id')
            ->paginate(25)
            ->withQueryString()
            ->through($this->summary(...));

        return response()->json($notices);
    }

    public function show(Notice $notice, RuleExplainer $rules): JsonResponse
    {
        return response()->json($this->summary($notice) + [
            'details' => $notice->details,
            'payload' => $notice->payload,
            'explanation' => $notice->diagnosis ? $rules->explain($notice, 'en')->toArray() : null,
            'attempts' => $notice->attempts->map->only(['corrected', 'status_code', 'response', 'duration_ms', 'created_at']),
        ]);
    }

    private function summary(Notice $notice): array
    {
        return [
            'id' => $notice->id,
            'source' => $notice->source->slug,
            'external_id' => $notice->external_id,
            'type' => $notice->type,
            'status' => $notice->status,
            'diagnosis' => $notice->diagnosis,
            'received_at' => $notice->created_at,
        ];
    }
}
