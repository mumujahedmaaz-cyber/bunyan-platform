@extends('layouts.admin')

@section('title', 'النظرة العامة والمؤشرات — لوحة تحكم بنيان')
@section('header_title', 'النظرة العامة ومؤشرات الأثر')

@section('page_description', 'تابع الطلبات والتسليمات والعوائق التي تحتاج إجراءً.')

@section('content')
<section class="card operations-queue" aria-labelledby="operations-queue-title">
    <h2 id="operations-queue-title">مهام تحتاج إجراءً</h2>
    <ul>
        @forelse($workRuns as $run)
            <li>
                <strong>{{ $run->cohort_title }}</strong>
                <div class="home-actions">
                    @can('screen-applications')
                        @if($applications->has($run->id))
                            <a class="text-link" href="{{ route('admin.runs.applications.index', [$run, 'status' => 'under_review']) }}">طلبات للفرز ({{ $applications[$run->id] }})</a>
                        @endif
                    @endcan
                    @can('view-bootcamp')
                        @if($run->program_type === 'bootcamp' && $submissions->has($run->id))
                            <a class="text-link" href="{{ route('admin.bootcamp.workspace', $run) }}#submissions">تسليمات للمراجعة ({{ $submissions[$run->id] }})</a>
                        @endif
                        @if($run->program_type === 'bootcamp' && $blockers->has($run->id))
                            <a class="text-link" href="{{ route('admin.bootcamp.workspace', $run) }}#blockers">عوائق للمتابعة ({{ $blockers[$run->id] }})</a>
                        @endif
                    @endcan
                </div>
            </li>
        @empty
            <li>لا توجد طلبات أو تسليمات أو عوائق بانتظار إجراء.</li>
        @endforelse
    </ul>
</section>

<!-- Outbox & System Health Summary -->
<div class="operations-metrics" style="display: grid; grid-template-columns: repeat(auto-fit, minmax(200px, 1fr)); gap: 1.25rem; margin-bottom: 2rem;">
    <div class="card" style="margin-bottom: 0; border-right: 4px solid var(--sand);">
        <small style="color: var(--muted-stone); font-weight: 700;">طابور الأتمتة (Outbox المعلق)</small>
        <div style="font-size: 2rem; font-weight: 900; color: var(--sand);">{{ $outboxSummary['pending'] }}</div>
    </div>
    <div class="card" style="margin-bottom: 0; border-right: 4px solid var(--warning);">
        <small style="color: var(--muted-stone); font-weight: 700;">مهام قيد المعالجة (Processing)</small>
        <div style="font-size: 2rem; font-weight: 900; color: var(--warning);">{{ $outboxSummary['processing'] }}</div>
    </div>
    <div class="card" style="margin-bottom: 0; border-right: 4px solid var(--danger);">
        <small style="color: var(--muted-stone); font-weight: 700;">أحداث فاشلة نهائياً (Failed Permanent)</small>
        <div style="font-size: 2rem; font-weight: 900; color: var(--danger);">{{ $outboxSummary['failed_permanent'] }}</div>
    </div>
    <div class="card" style="margin-bottom: 0; border-right: 4px solid #D35400;">
        <small style="color: var(--muted-stone); font-weight: 700;">إشعارات فشلت أو تتطلب مراجعة</small>
        <div style="font-size: 2rem; font-weight: 900; color: #D35400;">
            {{ $outboxSummary['notification_failed'] + $outboxSummary['notification_ambiguous'] }}
        </div>
    </div>
</div>

<!-- Site Metrics Management Card -->
<div class="card">
    <div style="display: flex; justify-content: space-between; align-items: center; margin-bottom: 1.5rem; flex-wrap: wrap; gap: 1rem;">
        <div>
            <h2 class="card-title" style="margin-bottom: 0.25rem;">مؤشرات الأثر العام</h2>
            <p style="color: var(--muted-stone); font-size: 0.9rem;">
                يتم احتساب القيمة الإجمالية المعروضة للجمهور بالمعادلة: (القيمة التأسيسية التاريخية + القيمة المباشرة الحية).
            </p>
        </div>
        <form action="{{ route('admin.metrics.recalculate') }}" method="POST">
            @csrf
            <button type="submit" class="btn-cta">
                <x-icon name="refresh" /> إعادة احتساب المؤشرات الحية الآن
            </button>
        </form>
    </div>

    <div class="table-responsive">
        <table class="admin-table">
            <thead>
                <tr>
                    <th style="min-width: 220px;">المؤشر</th>
                    <th style="width: 130px;">الأساس التاريخي</th>
                    <th>القيمة الحية</th>
                    <th>الإجمالي المعروض</th>
                    <th>الظهور في الرئيسية</th>
                    <th style="width: 90px;">الترتيب</th>
                    <th>آخر احتساب</th>
                    <th>إجراء</th>
                </tr>
            </thead>
            <tbody>
                @foreach($metrics as $metric)
                    <tr>
                        <td>
                            <div style="display: flex; align-items: center; gap: 0.65rem;">
                                <span style="display: inline-flex; align-items: center; justify-content: center; width: 24px; height: 24px; color: var(--accent-orange); font-size: 1.1rem; flex-shrink: 0;">
                                    @switch($metric->metric_key)
                                        @case('page_views_total') <x-icon name="search" /> @break
                                        @case('total_applications_submitted') <x-icon name="book" /> @break
                                        @case('unique_applicants_count') <x-icon name="users" /> @break
                                        @case('total_accepted_seats') <x-icon name="award" /> @break
                                        @case('unique_beneficiaries_count') <x-icon name="star" /> @break
                                        @case('bootcamp_graduates_count') <x-icon name="award" /> @break
                                        @case('verified_workshop_attendances') <x-icon name="award" /> @break
                                        @case('completed_bootcamp_runs') <x-icon name="layers" /> @break
                                        @case('completed_workshop_runs') <x-icon name="layers" /> @break
                                        @default <x-icon name="chart" />
                                    @endswitch
                                </span>
                                <strong style="font-weight: 700; color: var(--text-earth-dark); font-size: 0.95rem;">
                                    {{ $metric->label_ar }}
                                </strong>
                            </div>
                        </td>
                        <td>
                            <input form="metric-form-{{ $metric->id }}" type="number" name="historical_base_value" value="{{ $metric->historical_base_value }}" class="form-control" min="0" style="padding: 0.35rem 0.5rem; font-size: 0.85rem;">
                        </td>
                        <td>
                            <span style="font-weight: 700; color: var(--accent-orange); font-size: 1.05rem;">
                                {{ number_format($metric->cached_live_value) }}
                            </span>
                        </td>
                        <td>
                            <span style="font-weight: 900; color: var(--text-earth-dark); font-size: 1.1rem;">
                                {{ number_format($metric->display_total) }}
                            </span>
                        </td>
                        <td>
                            <select form="metric-form-{{ $metric->id }}" name="is_visible_on_home" class="form-control" style="padding: 0.35rem 0.5rem; font-size: 0.85rem;">
                                <option value="1" {{ $metric->is_visible_on_home ? 'selected' : '' }}>ظاهر </option>
                                <option value="0" {{ ! $metric->is_visible_on_home ? 'selected' : '' }}>مخفي </option>
                            </select>
                        </td>
                        <td>
                            <input form="metric-form-{{ $metric->id }}" type="number" name="display_order" value="{{ $metric->display_order }}" class="form-control" min="1" max="100" style="padding: 0.35rem 0.5rem; font-size: 0.85rem;">
                        </td>
                        <td style="font-size: 0.8rem; color: var(--muted-stone);">
                            {{ $metric->last_recalculated_at ? $metric->last_recalculated_at->format('Y-m-d H:i') : 'لم يُحتسب' }}
                        </td>
                        <td>
                            <form id="metric-form-{{ $metric->id }}" action="{{ route('admin.metrics.update', $metric) }}" method="POST">
                                @csrf
                                @method('PATCH')
                                <button type="submit" class="btn-secondary" style="padding: 0.35rem 0.75rem; font-size: 0.8rem;">
                                    حفظ
                                </button>
                            </form>
                        </td>
                    </tr>
                @endforeach
            </tbody>
        </table>
    </div>
</div>
@endsection
