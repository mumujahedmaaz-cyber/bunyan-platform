@extends('layouts.public')

@section('title', e($program->title) . ' — ' . e($run->cohort_title) . ' | بنيان')
@section('body_class', 'program-page')

@push('styles')
<style>
    .run-header-card {
        background: var(--surface-2);
        border: 2px solid var(--card-border);
        border-radius: 20px;
        padding: 2.5rem;
        margin-bottom: 2.5rem;
        box-shadow: var(--shadow-subtle);
    }
    .run-meta-grid {
        display: grid;
        grid-template-columns: repeat(auto-fit, minmax(200px, 1fr));
        gap: 1.25rem;
        margin-top: 1.5rem;
        padding-top: 1.5rem;
        border-top: 1px solid var(--card-border);
    }
    .meta-box {
        background: var(--bg-sand-light);
        padding: 0.9rem 1.2rem;
        border-radius: 10px;
        border: 1px solid var(--card-border);
    }
    .meta-box small {
        display: block;
        color: var(--muted-stone);
        font-weight: 500;
        margin-bottom: 0.25rem;
    }
    .meta-box strong {
        color: var(--text-earth-dark);
        font-size: 1.05rem;
    }
    .form-card {
        background: var(--surface-2);
        border: 2px solid var(--card-border);
        border-radius: 18px;
        padding: 2.5rem;
        margin-bottom: 3rem;
        box-shadow: var(--shadow-subtle);
    }
    .section-heading {
        font-size: 1.5rem;
        font-weight: 800;
        color: var(--text-earth-dark);
        margin-bottom: 1.5rem;
        padding-bottom: 0.5rem;
        border-bottom: 2px solid var(--bg-sand);
    }
    .form-group {
        margin-bottom: 1.5rem;
    }
    .form-group label {
        display: block;
        font-weight: 700;
        margin-bottom: 0.45rem;
        color: var(--text-earth-dark);
        font-size: 0.95rem;
    }
    .form-control {
        width: 100%;
        padding: 0.75rem 1rem;
        border: 1px solid var(--card-border);
        border-radius: 8px;
        font-family: 'Alexandria', sans-serif;
        font-size: 1rem;
        color: var(--text-earth);
        background-color: var(--bg-sand-light);
    }
    .form-control:focus {
        outline: none;
        border-color: var(--accent-orange);
        background-color: var(--surface-2);
    }
    .radio-group, .checkbox-group {
        display: flex;
        flex-direction: column;
        gap: 0.5rem;
        margin-top: 0.5rem;
    }
    .radio-option, .checkbox-option {
        display: flex;
        align-items: center;
        gap: 0.6rem;
        cursor: pointer;
        font-size: 0.95rem;
    }
</style>
@endpush

@section('content')
<nav class="breadcrumb" aria-label="مسار الصفحة"><a href="{{ route('public.home') }}#programs">دليل البرامج</a><span>/</span><span>{{ $run->cohort_title }}</span></nav><div class="run-layout">
<!-- Program Run Header Card -->
<div class="run-header-card">
    <div class="program-run-lead">
        <div style="display: flex; justify-content: space-between; align-items: flex-start; flex-wrap: wrap; gap: 1rem; margin-bottom: 1rem;">
            <div>
                <span style="display: inline-block; padding: 0.25rem 0.75rem; border-radius: 6px; font-size: 0.85rem; font-weight: 700; background-color: {{ $program->type === 'bootcamp' ? 'var(--surface-3)' : 'var(--surface-3)' }}; color: {{ $program->type === 'bootcamp' ? 'var(--sand)' : 'var(--sand)' }}; margin-bottom: 0.5rem;">
                    {{ $program->type === 'bootcamp' ? 'معسكر تدريبي مكثف' : 'ورشة عمل تفاعلية' }}
                </span>
                <h1 style="font-size: 2.2rem; font-weight: 900; color: var(--text-earth-dark);">{{ $program->title }}</h1>
                <p style="font-size: 1.2rem; color: var(--accent-orange); font-weight: 700;">{{ $run->cohort_title }} <bdi dir="ltr">{{ $run->run_code }}</bdi></p>
            </div>
            <div>
                @if($run->registrationIsOpen())
                    <span style="background: var(--success-bg); color: var(--success); padding: 0.5rem 1rem; border-radius: 8px; font-weight: 700; font-size: 0.95rem;">
                         التسجيل متاح الآن
                    </span>
                @elseif($run->status === 'registration_open' && $run->registration_starts_at?->isFuture())
                    <span>لم يبدأ التسجيل بعد. يفتح في <bdi>{{ $run->registration_starts_at->format('Y-m-d H:i') }} {{ config('app.timezone') }}</bdi></span>
                @elseif($run->status === 'ongoing')
                    <span style="background: var(--surface-3); color: var(--sand); padding: 0.5rem 1rem; border-radius: 8px; font-weight: 700; font-size: 0.95rem;">
                         الدفعة جارية حالياً
                    </span>
                @else
                    <span style="background: var(--warning-bg); color: var(--warning); padding: 0.5rem 1rem; border-radius: 8px; font-weight: 700; font-size: 0.95rem;">
                        التسجيل مغلق
                    </span>
                @endif
            </div>
        </div>

        <x-program-image :type="$program->type" sizes="(max-width: 700px) calc(100vw - 64px), 280px" />
    </div>

    <div style="font-size: 1.05rem; line-height: 1.8; color: var(--text-earth); margin-bottom: 1.5rem;">
        {{ $program->short_description }}
        @if($run->participant_requirements)
            <p><strong>لمن هذا البرنامج؟</strong> {{ $run->participant_requirements }}</p>
        @endif
        @if($run->time_commitment)
            <p><strong>الوقت المطلوب</strong> {{ $run->time_commitment }}</p>
        @endif
        <p>التسجيل للبالغين (18 سنة فما فوق).</p>
        <p>{{ $run->program_type === 'bootcamp'
            ? 'شهادة إتمام المعسكر تعتمد على اجتياز المراحل وتحقيق متطلبات المهام والحضور.'
            : 'شهادة حضور الورشة تُصدر بعد تأكيد الحضور.' }}</p>
        <a class="text-link" href="{{ route('public.applications.status') }}">سبق وقدّمت؟ تابع طلبك</a>
    </div>

    @if(!empty($program->full_content))
        <div style="background: var(--bg-sand-light); border-radius: 12px; padding: 1.5rem; margin-bottom: 1.5rem; line-height: 1.8; color: var(--text-earth);">
            {!! nl2br(e($program->full_content)) !!}
        </div>
    @endif

    @if($run->registrationIsOpen() && $run->activeFormVersion)
        <a href="#apply" class="btn-cta application-jump">انتقل إلى نموذج التقديم <x-icon name="arrow" /></a>
    @endif
    <div class="run-meta-grid">
        @if($run->instructor_or_lead_name)
            <div class="meta-box">
                <small>المدرب / قائد المسار</small>
                <strong>{{ $run->instructor_or_lead_name }}</strong>
            </div>
        @endif
        @if($run->starts_at)
            <div class="meta-box">
                <small>تاريخ البدء</small>
                <strong>{{ $run->starts_at->format('Y-m-d') }}</strong>
            </div>
        @endif
        @if($run->ends_at)
            <div class="meta-box">
                <small>تاريخ الانتهاء</small>
                <strong>{{ $run->ends_at->format('Y-m-d') }}</strong>
            </div>
        @endif
        @if($run->capacity_limit)
            <div class="meta-box">
                <small>الطاقة الاستيعابية</small>
                <strong>{{ $run->capacity_limit }} مقعد</strong>
            </div>
        @endif
    </div>
</div>

<!-- Application Form or Closed Notice -->
@if($run->registrationIsOpen() && $run->activeFormVersion)
    <div class="form-card" id="apply">
        <h2 class="section-heading">التقديم للدفعة</h2>
        <p style="color: var(--muted-stone); margin-bottom: 2rem;">
            بعد إرسال النموذج، افتح رابط التأكيد الذي يصلك بالبريد حتى يبدأ الفريق بمراجعة طلبك.
        </p>

        <form action="{{ route('public.runs.apply', ['programSlug' => $program->slug, 'runCode' => $run->run_code]) }}" method="POST">
            @csrf
            <input type="hidden" name="traffic_source" value="{{ $trafficSource }}">

            <h3 class="form-section-label">بياناتك الأساسية</h3>
            <div class="field-grid">
                <div class="form-group">
                    <label for="full_name">الاسم الكامل (الثلاثي) *</label>
                    <input type="text" name="full_name" id="full_name" autocomplete="name" class="form-control" required maxlength="150" value="{{ old('full_name') }}">
                </div>

                <div class="form-group">
                    <label for="email">البريد الإلكتروني الأساسي *</label>
                    <input type="email" name="email" id="email" autocomplete="email" class="form-control" required maxlength="255" value="{{ old('email') }}">
                </div>
            </div>

            <details class="application-optional" @if($errors->hasAny(['phone', 'telegram_username', 'github_url', 'linkedin_url'])) open @endif>
                <summary>بيانات إضافية (اختيارية)</summary>
            <div class="field-grid">
                <div class="form-group">
                    <label for="phone">رقم الهاتف (مع الرمز الدولي)</label>
                    <input type="text" name="phone" id="phone" class="form-control" maxlength="30" value="{{ old('phone') }}">
                </div>

                <div class="form-group">
                    <label for="telegram_username">معرّف تيليغرام (اختياري)</label>
                    <input type="text" name="telegram_username" id="telegram_username" class="form-control" maxlength="100" placeholder="@username" value="{{ old('telegram_username') }}">
                </div>
            </div>

            <div class="field-grid">
                <div class="form-group">
                    <label for="github_url">رابط حساب غيتهاب (GitHub)</label>
                    <input type="url" name="github_url" id="github_url" class="form-control" maxlength="255" placeholder="https://github.com/..." value="{{ old('github_url') }}">
                </div>

                <div class="form-group">
                    <label for="linkedin_url">رابط حساب لينكد إن (LinkedIn)</label>
                    <input type="url" name="linkedin_url" id="linkedin_url" class="form-control" maxlength="255" placeholder="https://linkedin.com/in/..." value="{{ old('linkedin_url') }}">
                </div>
            </div>

            </details>

            <!-- Dynamic Form Questions from schema_snapshot_json -->
            @php
                $questions = $run->activeFormVersion->schema_snapshot_json['questions'] ?? [];
            @endphp

            @if(!empty($questions))
                <div style="margin: 2rem 0; padding-top: 1.5rem; border-top: 2px dashed var(--card-border);">
                    <h3 style="font-size: 1.25rem; font-weight: 800; color: var(--text-earth-dark); margin-bottom: 1.25rem;">
                        أسئلة الاستمارة المخصصة للبرنامج
                    </h3>

                    @foreach($questions as $question)
                        @php
                            $uid = e($question['question_uid']);
                            $isRequired = !empty($question['required']);
                            $type = $question['type'] ?? 'short_text';
                            $label = $question['label_ar'] ?? $question['label'] ?? (['q_experience_level' => 'مستوى الخبرة البرمجية', 'q_experience' => 'خبرتك البرمجية', 'q_motivation' => 'ما الذي يدفعك للانضمام؟'][$question['question_uid']] ?? 'السؤال '.($loop->iteration));
                            $helpText = !empty($question['help_text']) ? e($question['help_text']) : null;
                        @endphp

                        <div class="form-group">
                            @if($type !== 'multi_select')
                                <label for="q_{{ $uid }}">
                                    {{ $label }} @if($isRequired)<span style="color: var(--accent-orange); font-weight: 900;">*</span>@endif
                                </label>
                            @endif

                            @if($helpText)
                                <small style="display: block; color: var(--muted-stone); margin-bottom: 0.4rem;">{{ $helpText }}</small>
                            @endif

                            @if($type === 'short_text')
                                <input type="text" name="answers[{{ $uid }}]" id="q_{{ $uid }}" class="form-control" {{ $isRequired ? 'required' : '' }} value="{{ old('answers.'.$uid) }}">

                            @elseif($type === 'long_text')
                                <textarea name="answers[{{ $uid }}]" id="q_{{ $uid }}" rows="4" class="form-control" {{ $isRequired ? 'required' : '' }}>{{ old('answers.'.$uid) }}</textarea>

                            @elseif($type === 'url')
                                <input type="url" name="answers[{{ $uid }}]" id="q_{{ $uid }}" class="form-control" placeholder="https://..." {{ $isRequired ? 'required' : '' }} value="{{ old('answers.'.$uid) }}">

                            @elseif($type === 'number')
                                <input type="number" name="answers[{{ $uid }}]" id="q_{{ $uid }}" class="form-control" {{ $isRequired ? 'required' : '' }} value="{{ old('answers.'.$uid) }}">

                            @elseif($type === 'single_select')
                                <select name="answers[{{ $uid }}]" id="q_{{ $uid }}" class="form-control" {{ $isRequired ? 'required' : '' }}>
                                    <option value="">-- اختر إجابة --</option>
                                    @foreach($question['options'] ?? [] as $opt)
                                        <option value="{{ e($opt) }}" {{ old('answers.'.$uid) === $opt ? 'selected' : '' }}>
                                            {{ e($opt) }}
                                        </option>
                                    @endforeach
                                </select>

                            @elseif($type === 'multi_select')
                                <fieldset class="checkbox-group" style="border: 0; padding: 0; min-inline-size: 0;">
                                    <legend>{{ $label }} @if($isRequired) (مطلوب) @endif</legend>
                                    @foreach($question['options'] ?? [] as $opt)
                                        <label class="checkbox-option">
                                            <input type="checkbox" name="answers[{{ $uid }}][]" value="{{ e($opt) }}" {{ is_array(old('answers.'.$uid)) && in_array($opt, old('answers.'.$uid)) ? 'checked' : '' }}>
                                            <span>{{ e($opt) }}</span>
                                        </label>
                                    @endforeach
                                </fieldset>

                            @elseif($type === 'rating_1_5')
                                <select name="answers[{{ $uid }}]" id="q_{{ $uid }}" class="form-control" {{ $isRequired ? 'required' : '' }}>
                                    <option value="">-- اختر تقييماً من 1 إلى 5 --</option>
                                    @for($i = 1; $i <= 5; $i++)
                                        <option value="{{ $i }}" {{ old('answers.'.$uid) == $i ? 'selected' : '' }}>
                                            {{ $i }} ({{ str_repeat('★', $i) }})
                                        </option>
                                    @endfor
                                </select>
                            @else
                                <input type="text" name="answers[{{ $uid }}]" id="q_{{ $uid }}" class="form-control" {{ $isRequired ? 'required' : '' }} value="{{ old('answers.'.$uid) }}">
                            @endif
                        </div>
                    @endforeach
                </div>
            @endif

            <h3 class="form-section-label">المراجعة والإرسال</h3>
            <div class="form-group" style="margin-top: 1.5rem;">
                <label class="checkbox-option" style="font-weight: 500;">
                    <input type="checkbox" name="privacy_consent" value="1" required {{ old('privacy_consent') ? 'checked' : '' }}>
                    <span>أوافق على استخدام بياناتي للفرز والتواصل التدريبي *</span>
                </label>
                <p><a class="text-link" href="{{ route('public.privacy') }}">اقرأ سياسة الخصوصية</a></p>
                <label>
                    <input type="checkbox" name="adult_confirmation" value="1" @checked(old('adult_confirmation')) required>
                    أؤكد أن عمري 18 سنة أو أكثر *
                </label>
                @error('adult_confirmation') <p role="alert">التسجيل متاح لمن أتمّ 18 سنة.</p> @enderror
            </div>

            <div style="text-align: center; margin-top: 2rem;">
                <button type="submit" class="btn-cta" style="font-size: 1.15rem; padding: 0.85rem 3rem;">
                    إرسال مسودة الطلب
                </button>
            </div>
        </form>
    </div>
@else
    <div class="form-card" style="text-align: center; padding: 3rem;">
        <h3 style="font-size: 1.4rem; color: var(--text-earth-dark); margin-bottom: 0.5rem;">التسجيل في هذه الدفعة غير متاح حالياً</h3>
        <p style="color: var(--muted-stone);">يرجى متابعة صفحة المنصة الرئيسية للاطلاع على الدفعات والبرامج المفتوحة الجديدة.</p>
        <a class="btn-secondary" href="{{ route('public.home') }}#programs" style="margin-top: 1rem;">استكشف البرامج الأخرى</a>
    </div>
@endif

</div>
<!-- Reviews Section -->
@if($reviews->isNotEmpty())
    <div style="margin-bottom: 3rem;">
        <h3 class="section-heading">تقييمات المشاركين في هذه الدفعة</h3>
        <div style="display: grid; grid-template-columns: repeat(auto-fill, minmax(300px, 1fr)); gap: 1.25rem;">
            @foreach($reviews as $rev)
                <div style="background: var(--surface-2); border: 1px solid var(--card-border); border-radius: 12px; padding: 1.25rem;">
                    <div style="color: var(--warning); margin-bottom: 0.5rem;">
                        {{ str_repeat('★', $rev->rating) }}{{ str_repeat('☆', 5 - $rev->rating) }}
                    </div>
                    <p style="font-size: 0.95rem; color: var(--text-earth); margin-bottom: 0.75rem;">
                        "{{ $rev->comment }}"
                    </p>
                    <div style="display: flex; justify-content: space-between; font-size: 0.85rem; color: var(--muted-stone);">
                        <strong>{{ $rev->student?->full_name }}</strong>
                        <span style="color: var(--success);">حضور موثق ✓</span>
                    </div>
                </div>
            @endforeach
        </div>
    </div>
@endif

<!-- Verified Review Submission Box -->
<details class="card review-entry" id="reviews" @if(session('review_token_sent') || session('review_success') || $errors->has('review_error') || $errors->has('review_token') || $errors->has('rating') || $errors->has('comment') || request('token')) open @endif style="margin-bottom: 3rem; max-width: 880px; margin-inline: auto;"><summary>هل شاركت في البرنامج؟ اكتب تقييمك الموثق</summary>
    <h3 style="font-size: 1.3rem; font-weight: 800; color: var(--text-earth-dark); margin-bottom: 0.5rem; text-align: center;">
        هل حضرت هذه الدفعة أو تخرجت منها؟ شاركنا رأيك الموثق
    </h3>
    <p style="text-align: center; color: var(--muted-stone); font-size: 0.9rem; margin-bottom: 1.5rem;">
        يتم التحقق من هوية الكاتب عبر رمز تحقق لمرة واحدة يُرسل إلى بريدك الإلكتروني المسجل للتأكد من مصداقية التقييم.
    </p>

    @if(session('review_token_sent'))
        <div class="alert alert-success" style="margin-bottom: 1rem;">
            {{ session('review_token_sent') }}
        </div>
    @endif

    @if(session('review_success'))
        <div class="alert alert-success" style="margin-bottom: 1rem;">
            {{ session('review_success') }}
        </div>
    @endif

    @error('review_error')
        <div class="alert alert-error" style="margin-bottom: 1rem;">
            {{ $message }}
        </div>
    @enderror

    <!-- الخطوة 1: طلب رمز التحقق -->
    <div style="background: var(--bg-surface, var(--sand)); border: 1px solid var(--border); border-radius: 8px; padding: 1.25rem; margin-bottom: 1.5rem;">
        <h4 style="margin-top: 0; margin-bottom: 0.5rem; font-size: 1rem; color: var(--color-primary, var(--sand));">1. طلب رمز التحقق للبريد المسجل</h4>
        <p style="font-size: 0.875rem; color: var(--secondary-text); margin-bottom: 1rem;">
            أدخل بريدك الإلكتروني المسجل في البرنامج لاستلام رمز التحقق لمرة واحدة.
        </p>
        <form action="{{ route('public.reviews.request_token') }}" method="POST" style="display: flex; gap: 0.75rem; flex-wrap: wrap;">
            @csrf
            <input type="hidden" name="program_run_id" value="{{ $run->id }}">
            <input type="email" name="email" aria-label="البريد الإلكتروني المسجل لاستلام رمز التقييم" class="form-control" style="flex: 1; min-width: 220px;" required placeholder="email@example.com" value="{{ old('email') }}">
            <button type="submit" class="btn-cta" style="padding: 0.5rem 1.25rem; font-size: 0.875rem;">
                إرسال الرمز للبريد
            </button>
        </form>
    </div>

    <!-- الخطوة 2: إرسال التقييم الموثق -->
    <form action="{{ route('public.reviews.store') }}" method="POST" style="background: var(--bg-surface, var(--sand)); border: 1px solid var(--border); border-radius: 8px; padding: 1.25rem;">
        @csrf
        <input type="hidden" name="program_run_id" value="{{ $run->id }}">

        <h4 style="margin-top: 0; margin-bottom: 1rem; font-size: 1rem; color: var(--color-primary, var(--sand));">2. إرسال التقييم برمز التحقق</h4>

        <div class="form-group">
            <label for="rev_token">رمز التحقق المستلم بالبريد الإلكتروني *</label>
            <input type="text" name="review_token" id="rev_token" class="form-control" required placeholder="أدخل رمز التحقق (Review Token)" value="{{ request('token', old('review_token')) }}">
        </div>

        <div class="form-group">
            <label for="rev_rating">التقييم (من 1 إلى 5) *</label>
            <select name="rating" id="rev_rating" class="form-control" required>
                <option value="5" @selected((int) old('rating', 5) === 5)> ممتاز (5 من 5)</option>
                <option value="4" @selected((int) old('rating', 5) === 4)> جيد جداً (4 من 5)</option>
                <option value="3" @selected((int) old('rating', 5) === 3)> جيد (3 من 5)</option>
                <option value="2" @selected((int) old('rating', 5) === 2)> مقبول (2 من 5)</option>
                <option value="1" @selected((int) old('rating', 5) === 1)> ضعيف (1 من 5)</option>
            </select>
        </div>

        <div class="form-group">
            <label for="rev_comment">تعليقك وتقييمك للتجربة التعليمية *</label>
            <textarea name="comment" id="rev_comment" rows="3" class="form-control" required minlength="10" maxlength="1000">{{ old('comment') }}</textarea>
        </div>

        <div style="text-align: center; margin-top: 1.25rem;">
            <button type="submit" class="btn-cta" style="padding: 0.65rem 2rem;">
                إرسال التقييم الموثق
            </button>
        </div>
    </form>
</details>
@endsection
