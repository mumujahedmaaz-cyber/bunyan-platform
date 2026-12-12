@extends('layouts.admin')

@section('title', 'معرفة سداد — بُنيان')
@section('header_title', 'معرفة سداد العامة')

@section('content')
<section class="card" aria-labelledby="knowledge-editor">
    <h2 id="knowledge-editor" class="card-title">{{ $editing ? 'تعديل نص موثّق' : 'إضافة معرفة رسمية' }}</h2>
    <p>أضف معلومات عامة من مصادر بُنيان الرسمية فقط. لا تضف بيانات طلاب أو أسراراً. كل تعديل يحتاج إعادة اعتماد، وتحتاج النصوص مراجعة كل 180 يوماً.</p>
    <p>للمستندات: ارفع مقتطفاً بصيغة TXT أو Markdown بترميز UTF-8، أو انسخ النص المعتمد من PDF بعد مراجعته. قسّم المستند الطويل إلى موضوعات قصيرة؛ الحد 6000 حرف. المواعيد وحالة التسجيل تؤخذ مباشرة من الدفعات المنشورة.</p>
    <form method="POST" enctype="multipart/form-data" action="{{ $editing ? route('admin.saddad.knowledge.update', $editing) : route('admin.saddad.knowledge.store') }}">
        @csrf
        @if($editing) @method('PATCH') @endif
        <div class="form-group">
            <label for="knowledge-title">السؤال أو عنوان الموضوع</label>
            <input id="knowledge-title" class="form-control" name="question_or_title" required maxlength="300" value="{{ old('question_or_title', $editing?->question_or_title) }}">
        </div>
        <div class="form-group">
            <label for="knowledge-answer">النص العربي المعتمد — أو ارفع مستنداً أدناه</label>
            <textarea id="knowledge-answer" class="form-control" name="answer_markdown" rows="8" maxlength="6000">{{ old('answer_markdown', $editing?->answer_markdown) }}</textarea>
        </div>
        <div class="form-group">
            <label for="knowledge-document">مقتطف من مستند رسمي (اختياري، حتى 24 كيلوبايت)</label>
            <input id="knowledge-document" type="file" name="document" accept=".txt,.md,text/plain,text/markdown">
            <p>عند رفع ملف يُستخدم نصه بدلاً من النص المكتوب.</p>
        </div>
        <div class="form-group">
            <label for="knowledge-source">رابط المصدر الرسمي على موقع بُنيان (HTTPS)</label>
            <input id="knowledge-source" class="form-control" type="url" dir="ltr" name="source_reference_url" required maxlength="500" value="{{ old('source_reference_url', $editing?->source_reference_url) }}">
        </div>
        <button class="btn-primary" type="submit">حفظ للمراجعة</button>
        @if($editing)<a class="btn-secondary" href="{{ route('admin.saddad.knowledge.index') }}">إلغاء التعديل</a>@endif
    </form>
</section>
<section class="card" aria-labelledby="knowledge-items">
    <h2 id="knowledge-items" class="card-title">النصوص والمصادر ({{ $items->total() }})</h2>
    <p>يبحث سداد في أحدث 100 نص عام معتمد، بالإضافة إلى محتوى البرامج المنشورة. اعتمد النصوص فقط بعد تدقيقها.</p>
    @forelse($items as $item)
        <article class="card">
            <h3>{{ $item->question_or_title }}</h3>
            <p>الإصدار {{ $item->version_number }} · {{ match($item->status) { 'approved_published' => 'معتمد', 'archived' => 'مؤرشف', default => 'قيد المراجعة' } }} · {{ $item->visibility_scope === 'public_bot_and_web' ? 'نشر عام' : 'غير متاح للمساعد العام' }}</p>
            <p>آخر مراجعة: {{ $item->last_reviewed_at?->format('Y-m-d') ?? 'لم يُراجع بعد' }}</p>
            <details><summary>قراءة النص والمصدر</summary><p>{{ $item->answer_markdown }}</p><p dir="ltr">{{ $item->source_reference_url }}</p></details>
            <a class="btn-secondary" href="{{ route('admin.saddad.knowledge.index', ['edit' => $item->id]) }}">تعديل وإعادة مراجعة</a>
            <form method="POST" action="{{ route('admin.bootcamp.kb.approve', $item) }}">
                @csrf
                <input type="hidden" name="visibility_scope" value="public_bot_and_web">
                <button class="btn-primary" type="submit">اعتماد للنشر العام وتجديد المراجعة</button>
            </form>
            @if($item->status !== 'archived')
            <form method="POST" action="{{ route('admin.saddad.knowledge.destroy', $item) }}">
                @csrf @method('DELETE')
                <button class="btn-secondary" type="submit">أرشفة وإيقاف النشر</button>
            </form>
            @endif
        </article>
    @empty
        <p>لا توجد نصوص بعد. ابدأ بسؤال شائع ومقتطف موثّق من مستند رسمي. البرامج المنشورة متاحة لسداد تلقائياً.</p>
    @endforelse
    {{ $items->links() }}
</section>
@endsection
