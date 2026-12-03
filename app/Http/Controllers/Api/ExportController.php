<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Document;
use Illuminate\Http\JsonResponse;

class ExportController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $byOwner = Document::query()
            ->selectRaw('owner, count(*) as total')
            ->groupBy('owner')
            ->orderByDesc('total')
            ->get();

        return response()->json([
            'generated_at' => now()->toIso8601String(),
            'documents' => [
                'total' => Document::query()->count(),
                'by_owner' => $byOwner,
            ],
        ]);
    }
}
