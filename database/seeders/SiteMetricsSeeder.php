<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\SiteMetric;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\DB;

class SiteMetricsSeeder extends Seeder
{
    public const METRICS = [
        'page_views_total' => 'إجمالي مشاهدات الصفحات',
        'total_applications_submitted' => 'إجمالي طلبات التسجيل المقدّمة',
        'unique_applicants_count' => 'عدد المتقدمين الفريدين',
        'total_accepted_seats' => 'إجمالي المقاعد المقبولة',
        'unique_beneficiaries_count' => 'عدد المستفيدين الفريدين',
        'bootcamp_graduates_count' => 'عدد خريجي المعسكرات',
        'verified_workshop_attendances' => 'إجمالي حالات حضور الورش الموثّقة',
        'completed_bootcamp_runs' => 'عدد دفعات المعسكرات المكتملة',
        'completed_workshop_runs' => 'عدد الورش المكتملة',
    ];

    public function run(): void
    {
        DB::transaction(function (): void {
            $order = 1;
            foreach (self::METRICS as $key => $label) {
                // Re-running must not reset historical totals, live counts, labels or admin settings.
                SiteMetric::firstOrCreate(['metric_key' => $key], [
                    'label_ar' => $label,
                    'historical_base_value' => 0,
                    'cached_live_value' => 0,
                    'is_visible_on_home' => true,
                    'display_order' => $order++,
                ]);
            }
        });
    }
}
