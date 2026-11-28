<?php

namespace App\Http\Controllers;

use App\Models\Fatwa;
use App\Services\AccessControl;
use Illuminate\Http\Request;
use Illuminate\Validation\Rule;

class FatwaAdminController extends Controller
{
    /**
     * Management list: every fatwa regardless of status (the public index only shows
     * published ones). Status tab + free-text search + pagination, with one query for
     * the counters shown in the banner and the tabs.
     */
    public function index(Request $request)
    {
        $status = (string) $request->query('status', 'all');
        abort_unless(in_array($status, ['all', 'published', 'draft'], true), 404);

        $byStatus = Fatwa::query()
            ->selectRaw('status, COUNT(*) as total')
            ->groupBy('status')
            ->pluck('total', 'status');

        $counts = [
            'all' => (int) $byStatus->sum(),
            'published' => (int) ($byStatus['published'] ?? 0),
            'draft' => (int) ($byStatus['draft'] ?? 0),
            'views' => (int) Fatwa::sum('views_count'),
        ];

        $query = Fatwa::with('creator');
        if ($status !== 'all') {
            $query->where('status', $status);
        }

        $q = trim((string) $request->query('q', ''));
        foreach (preg_split('/\s+/', $q, -1, PREG_SPLIT_NO_EMPTY) as $word) {
            $like = '%' . addcslashes($word, '%_\\') . '%';
            $query->where(function ($w) use ($like) {
                $w->where('title', 'like', $like)
                    ->orWhere('question', 'like', $like)
                    ->orWhere('category', 'like', $like);
            });
        }

        $fatwas = $query->orderByDesc('created_at')->orderByDesc('id')
            ->paginate(15)
            ->withQueryString();

        return view('fatwa.admin-index', compact('fatwas', 'status', 'counts', 'q'));
    }

    public function store(Request $request)
    {
        $data = $this->validated($request);
        $data['slug'] = Fatwa::nextSlug($data['title']);
        $data['created_by'] = AccessControl::user()->id;

        if ($data['status'] === 'published' && empty($data['published_at'])) {
            $data['published_at'] = now();
        }

        $fatwa = Fatwa::create($data);

        Helper::auditTrail('Fatwa Created', 'Fatwa', $fatwa->id, 'success', null, $data, "Published a new fatwa: \"{$fatwa->title}\".");

        return response()->json(['status' => true, 'message' => 'Fatwa saved successfully.', 'fatwa' => $fatwa]);
    }

    /**
     * Returns the raw record as JSON so the edit modal can populate itself,
     * matching the pattern your Nikah edit modal already uses.
     */
    public function edit(Fatwa $fatwa)
    {
        return response()->json(['status' => true, 'data' => $fatwa]);
    }

    public function update(Request $request, Fatwa $fatwa)
    {
        $data = $this->validated($request, $fatwa->id);

        if ($data['title'] !== $fatwa->title) {
            $data['slug'] = Fatwa::nextSlug($data['title']);
        }

        if ($data['status'] === 'published' && !$fatwa->published_at) {
            $data['published_at'] = now();
        }

        $fatwa->update($data);

        Helper::auditTrail('Fatwa Updated', 'Fatwa', $fatwa->id, 'success', null, $data, "Updated fatwa: \"{$fatwa->title}\".");

        return response()->json(['status' => true, 'message' => 'Fatwa updated successfully.', 'fatwa' => $fatwa->fresh()]);
    }

    public function destroy(Fatwa $fatwa)
    {
        $title = $fatwa->title;
        $fatwa->delete();

        Helper::auditTrail('Fatwa Deleted', 'Fatwa', $fatwa->id, 'success', null, null, "Deleted fatwa: \"{$title}\".");

        return response()->json(['status' => true, 'message' => 'Fatwa deleted successfully.']);
    }

    /**
     * One-click publish/unpublish from the management table, without
     * opening the full edit modal.
     */
    public function toggleStatus(Fatwa $fatwa)
    {
        $fatwa->status = $fatwa->status === 'published' ? 'draft' : 'published';

        if ($fatwa->status === 'published' && !$fatwa->published_at) {
            $fatwa->published_at = now();
        }

        $fatwa->save();

        return response()->json(['status' => true, 'message' => 'Status updated.', 'new_status' => $fatwa->status]);
    }

    protected function validated(Request $request, ?int $ignoreId = null): array
    {
        return $request->validate([
            'title' => ['required', 'string', 'max:255'],
            'question' => ['required', 'string', 'max:2000'],
            'ruling' => ['required', 'string'],
            'category' => ['nullable', 'string', 'max:100'],
            'icon' => ['nullable', 'string', 'max:60'],
            'color' => ['nullable', 'string', 'max:20'],
            'quran_reference' => ['nullable', 'string'],
            'hadith_reference' => ['nullable', 'string'],
            'youtube_url' => ['nullable', 'url', 'max:255'],
            'status' => ['required', Rule::in(['draft', 'published'])],
        ]);
    }
}