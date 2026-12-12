<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\KnowledgeBaseItem;
use Illuminate\Contracts\View\View;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class SaddadKnowledgeController extends Controller
{
    public function index(Request $request): JsonResponse|View
    {
        $items = KnowledgeBaseItem::query()->latest('id')->paginate(20);
        if ($request->expectsJson()) {
            return response()->json($items);
        }
        $editing = $request->filled('edit') ? KnowledgeBaseItem::findOrFail($request->integer('edit')) : null;

        return view('admin.saddad-knowledge', compact('items', 'editing'));
    }

    public function store(Request $request): JsonResponse|RedirectResponse
    {
        $data = $this->validated($request);
        $item = KnowledgeBaseItem::create($data + [
            'category' => 'general_faq', 'status' => 'under_review', 'visibility_scope' => 'internal_staff_only',
            'owner_user_id' => $request->user()->id, 'documented_by' => $request->user()->id, 'version_number' => 1,
        ]);

        return $request->expectsJson() ? response()->json($item, 201)
            : redirect()->route('admin.saddad.knowledge.index')->with('status', 'حُفظ النص للمراجعة. اعتمده للنشر العام بعد التحقق من المصدر.');
    }

    public function update(Request $request, KnowledgeBaseItem $item): JsonResponse|RedirectResponse
    {
        $data = $this->validated($request);
        $item = DB::transaction(function () use ($item, $data): KnowledgeBaseItem {
            $locked = KnowledgeBaseItem::whereKey($item->id)->lockForUpdate()->firstOrFail();
            $locked->update($data + ['status' => 'under_review', 'visibility_scope' => 'internal_staff_only',
                'approved_by' => null, 'last_reviewed_at' => null, 'version_number' => $locked->version_number + 1]);

            return $locked;
        });

        return $request->expectsJson() ? response()->json($item)
            : redirect()->route('admin.saddad.knowledge.index')->with('status', 'حُفظ التعديل وأُوقف نشر النص حتى إعادة اعتماده.');
    }

    public function destroy(Request $request, KnowledgeBaseItem $item): JsonResponse|RedirectResponse
    {
        $item->update(['status' => 'archived']);

        return $request->expectsJson() ? response()->json(['status' => 'archived'])
            : redirect()->route('admin.saddad.knowledge.index')->with('status', 'أُرشف النص وأُوقف استخدامه في إجابات سداد.');
    }

    /** @return array{question_or_title: string, answer_markdown: string, source_reference_url: string} */
    private function validated(Request $request): array
    {
        $data = $request->validate([
            'question_or_title' => ['required', 'string', 'max:300'],
            'answer_markdown' => ['required_without:document', 'nullable', 'string', 'max:6000'],
            'document' => ['nullable', 'file', 'mimes:txt,md', 'max:24'],
            'source_reference_url' => ['required', app()->isProduction() ? 'url:https' : 'url:http,https', 'max:500', function (string $attribute, mixed $value, \Closure $fail): void {
                if (parse_url($value, PHP_URL_HOST) !== parse_url(config('app.url'), PHP_URL_HOST)) {
                    $fail('استخدم رابط المصدر الرسمي على موقع بُنيان.');
                }
            }],
        ]);
        if ($request->hasFile('document')) {
            $data['answer_markdown'] = $request->file('document')->getContent();
        }
        unset($data['document']);
        abort_if(! mb_check_encoding($data['answer_markdown'], 'UTF-8') || mb_strlen($data['answer_markdown']) > 6000
            || trim($data['answer_markdown']) === '', 422, 'أدخل نصاً عربياً موثّقاً بترميز UTF-8 لا يتجاوز 6000 حرف.');

        return $data;
    }
}
