<?php

namespace App\Http\Controllers\Api\V1;

use App\Http\Controllers\Controller;
use App\Models\Document;
use App\Models\DocumentActivity;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class DashboardController extends Controller
{
    public function stats(Request $request)
    {
        $user = $request->user();

        $visibleDocumentQuery = Document::query()->visibleTo($user);
        $totalDocuments = (clone $visibleDocumentQuery)->count();
        $totalDownloads = (int) ((clone $visibleDocumentQuery)->sum('download_count') ?? 0);

        $downloadsByCategory = (clone $visibleDocumentQuery)
            ->join('document_categories', 'documents.category_id', '=', 'document_categories.id')
            ->select('document_categories.title as label', DB::raw('COALESCE(SUM(documents.download_count), 0) as value'))
            ->groupBy('document_categories.title')
            ->orderByDesc('value')
            ->get();

        $downloadsByDepartment = (clone $visibleDocumentQuery)
            ->join('departments', 'documents.department_id', '=', 'departments.id')
            ->select('departments.name as label', DB::raw('COALESCE(SUM(documents.download_count), 0) as value'))
            ->groupBy('departments.name')
            ->orderByDesc('value')
            ->get();

        $topDocuments = (clone $visibleDocumentQuery)
            ->select('id', 'title', 'download_count', 'file_size', 'created_at')
            ->orderByDesc('download_count')
            ->orderByDesc('created_at')
            ->limit(5)
            ->get();

        return response()->json([
            'total_documents' => $totalDocuments,
            'total_downloads' => $totalDownloads,
            'downloads_by_category' => $downloadsByCategory,
            'downloads_by_department' => $downloadsByDepartment,
            'top_documents' => $topDocuments,
        ], 200);
    }

    public function activities(Request $request)
    {
        $user = $request->user();
        $limit = min(max((int) $request->integer('limit', 10), 1), 50);

        $visibleDocumentIds = Document::query()->visibleTo($user)->select('id');

        $activities = DocumentActivity::query()
            ->whereIn('document_id', $visibleDocumentIds)
            ->with([
                'user:id,name,email',
                'document:id,title,file_name,file_type',
            ])
            ->orderByDesc('created_at')
            ->orderByDesc('id')
            ->limit($limit)
            ->get();

        return response()->json($activities, 200);
    }
}
