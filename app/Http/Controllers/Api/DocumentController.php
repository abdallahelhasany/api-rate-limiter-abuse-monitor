<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Http\Requests\StoreDocumentRequest;
use App\Models\Document;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DocumentController extends Controller
{
    public function index(Request $request): JsonResponse
    {
        $documents = Document::query()->orderByDesc('id')->paginate(10);

        return response()->json([
            'data' => $documents->getCollection()->map(fn (Document $document) => [
                'id' => $document->id,
                'title' => $document->title,
                'owner' => $document->owner,
                'updated_at' => $document->updated_at?->toIso8601String(),
            ]),
            'meta' => [
                'page' => $documents->currentPage(),
                'per_page' => $documents->perPage(),
                'total' => $documents->total(),
            ],
        ]);
    }

    public function store(StoreDocumentRequest $request): JsonResponse
    {
        $identity = $request->attributes->get('rate_identity');

        $document = Document::create([
            'title' => $request->string('title')->toString(),
            'body' => $request->string('body')->toString(),
            'owner' => $request->filled('owner') ? $request->string('owner')->toString() : $identity->label,
        ]);

        return response()->json(['data' => [
            'id' => $document->id,
            'title' => $document->title,
            'owner' => $document->owner,
            'created_at' => $document->created_at?->toIso8601String(),
        ]], 201);
    }
}
