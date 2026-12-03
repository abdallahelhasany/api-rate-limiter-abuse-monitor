<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Document;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SearchController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $term = trim($request->string('q')->toString());

        if ($term === '') {
            return response()->json([
                'error' => 'missing_query',
                'message' => 'Pass a search term as ?q=...',
            ], 422);
        }

        $documents = Document::query()
            ->where(fn ($query) => $query->where('title', 'like', "%{$term}%")->orWhere('body', 'like', "%{$term}%"))
            ->orderBy('title')
            ->limit(20)
            ->get(['id', 'title', 'owner']);

        return response()->json([
            'query' => $term,
            'count' => $documents->count(),
            'data' => $documents,
        ]);
    }
}
