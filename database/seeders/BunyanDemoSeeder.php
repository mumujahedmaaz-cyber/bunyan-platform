<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Application;
use App\Models\BootcampStage;
use App\Models\Certificate;
use App\Models\Program;
use App\Models\ProgramFormVersion;
use App\Models\ProgramRun;
use App\Models\StageSession;
use App\Models\StageTask;
use App\Models\Student;
use App\Models\User;
use App\Services\Bootcamp\BootcampStageProgressionService;
use Illuminate\Database\Seeder;
use Illuminate\Support\Facades\Hash;

class BunyanDemoSeeder extends Seeder
{
    /**
     * Run the database seeds for demo preview.
     */
    public function run(): void
    {
        if (app()->isProduction()) {
            throw new \RuntimeException('BunyanDemoSeeder cannot be executed in the production environment.');
        }

        $this->call(SiteMetricsSeeder::class);

        // 1. Super Admin User
        $admin = User::firstOrCreate(
            ['email' => 'admin@bunyan.team'],
            [
                'name' => 'مدير منصة بنيان',
                'password' => Hash::make('BunyanSuperAdmin2026!'),
                'role' => 'admin',
                'telegram_chat_id' => 123456789,
                'is_active' => true,
            ]
        );


        // Demo Student User (for testing the Student Portal locally)
        $demoStudentUser = User::firstOrCreate(
            ['email' => 'student@bunyan.team'],
            [
                'name' => 'طالب تجريبي — بنيان',
                'password' => Hash::make('BunyanStudent2026!'),
                'role' => 'student',
                'is_active' => true,
            ]
        );

        $demoPortalStudent = Student::firstOrCreate(
            ['email' => 'student@bunyan.team'],
            [
                'user_id' => $demoStudentUser->id,
                'full_name' => 'طالب تجريبي — بنيان',
                'email_verified_at' => now(),
            ]
        );

        // 2. Demo Workshop
        $workshopProgram = Program::firstOrCreate(
            ['slug' => 'clean-code-workshop'],
            [
                'type' => 'workshop',
                'title' => 'ورشة عمل: كتابة شيفرات نظيفة وقابلة للصيانة (Clean Code)',
                'short_description' => 'دليل عملي لتطبيق مبادئ SOLID وأفضل ممارسات هندسة البرمجيات.',
                'full_content' => 'ورشة مكثفة لمهندسي البرمجيات تركز على كتابة شيفرات برمجية متينة، سهلة الصيانة، وتطبيق مبادئ التصميم النظيف واختبارات الوحدة.',
                'is_published_on_catalog' => true,
                'created_by' => $admin->id,
            ]
        );

        $workshopRun = ProgramRun::firstOrCreate(
            ['run_code' => 'WS-CLEAN-2026'],
            [
                'program_id' => $workshopProgram->id,
                'program_type' => 'workshop',
                'cohort_title' => 'الدفعة الأولى 2026',
                'status' => 'registration_open',
                'instructor_or_lead_name' => 'م. أحمد السالم',
                'registration_starts_at' => now()->subDays(5),
                'registration_ends_at' => now()->addDays(5),
                'starts_at' => now()->addDays(7),
                'ends_at' => now()->addDays(7)->addHours(3),
                'timezone_name' => 'Asia/Damascus',
                'capacity_limit' => 150,
                'live_meeting_url' => 'https://meet.google.com/bunyan-clean-code',
            ]
        );

        if (! $workshopRun->active_form_version_id) {
            $formVer = ProgramFormVersion::create([
                'program_run_id' => $workshopRun->id,
                'version_number' => 1,
                'schema_snapshot_json' => [
                    'questions' => [
                        [
                            'question_uid' => 'q_experience_level',
                            'label_ar' => 'ما هو مستواك الحالي في لغة PHP وهندسة البرمجيات؟',
                            'type' => 'single_select',
                            'required' => true,
                            'options' => ['مبتدئ', 'متوسط', 'متقدم'],
                        ],
                    ],
                ],
                'created_by' => $admin->id,
            ]);
            $workshopRun->update(['active_form_version_id' => $formVer->id]);
        }

        // 3. Demo Bootcamp
        $bootcampProgram = Program::firstOrCreate(
            ['slug' => 'fullstack-software-engineering'],
            [
                'type' => 'bootcamp',
                'title' => 'معسكر هندسة البرمجيات المتكاملة والأنظمة الموزعة',
                'short_description' => 'معسكر احترافي مكثف مبني على مشاريع واقعية وتصفية مرحلية عادلة.',
                'full_content' => 'معسكر شامل مدته 12 أسبوعاً يغطي هندسة النظم الخلفية المتقدمة بلغة PHP وLaravel، وقواعد بيانات MySQL المتطورة، والواجهات الأمامية، وتصميم المعماريات الموزعة.',
                'is_published_on_catalog' => true,
                'created_by' => $admin->id,
            ]
        );

        $bootcampRun = ProgramRun::firstOrCreate(
            ['run_code' => 'BC-FULLSTACK-2026'],
            [
                'program_id' => $bootcampProgram->id,
                'program_type' => 'bootcamp',
                'cohort_title' => 'الدفعة الرائدة 2026',
                'status' => 'ongoing',
                'instructor_or_lead_name' => 'فريق إرشاد بنيان',
                'registration_starts_at' => now()->subWeeks(3),
                'registration_ends_at' => now()->subWeeks(1),
                'starts_at' => now()->subWeeks(1),
                'ends_at' => now()->addWeeks(11),
                'timezone_name' => 'Asia/Damascus',
                'study_day_cutoff_hour' => 4,
                'capacity_limit' => 60,
                'telegram_group_id' => -100123456789,
            ]
        );

        if (! $bootcampRun->active_form_version_id) {
            $bcForm = ProgramFormVersion::create([
                'program_run_id' => $bootcampRun->id,
                'version_number' => 1,
                'schema_snapshot_json' => [
                    'questions' => [
                        [
                            'question_uid' => 'q_github_profile',
                            'label_ar' => 'رابط حسابك على GitHub أو معرض مشاريعك البرمجية',
                            'type' => 'url',
                            'required' => true,
                        ],
                        [
                            'question_uid' => 'q_weekly_commitment_hours',
                            'label_ar' => 'عدد الساعات الأسبوعية المتاحة للتفرغ التام للتدريب',
                            'type' => 'number',
                            'required' => true,
                        ],
                    ],
                ],
                'created_by' => $admin->id,
            ]);
            $bootcampRun->update(['active_form_version_id' => $bcForm->id]);
        }

        // 4. Bootcamp Stages, Tasks & Sessions
        $stage1 = BootcampStage::firstOrCreate(
            ['program_run_id' => $bootcampRun->id, 'stage_number' => 1],
            [
                'title' => 'المرحلة الأولى: هندسة قواعد البيانات ونمذجة النطاق',
                'description' => 'بناء أسس قواعد البيانات العلائقية الصارمة وخدمات المعاملات الآمنة.',
                'starts_at' => now()->subWeeks(1),
                'ends_at' => now()->addWeeks(2),
                'shield_refill_quota' => 2,
                'is_published' => true,
            ]
        );

        StageTask::firstOrCreate(
            ['stage_id' => $stage1->id, 'title' => 'مشروع تصفية: تصميم مخطط قاعدة بيانات التجارة الإلكترونية'],
            [
                'program_run_id' => $bootcampRun->id,
                'description' => 'تصميم مخطط قاعدة بيانات متكامل باستخدام القيود المركبة ومؤشرات الأداء.',
                'acceptance_criteria' => 'تطبيق قيود المفاتيح الأجنبية المركبة، وأعمدة التوليد الافتراضية، ومطابقة التشفير.',
                'is_mandatory_stage_project' => true,
                'base_points_reward' => 25,
                'improvement_points_reward' => 10,
                'deadline_at' => now()->addDays(5),
            ]
        );

        StageSession::firstOrCreate(
            ['stage_id' => $stage1->id, 'title' => 'جلسة نقاش معمارية: نمذجة النطاق ومعاملات ACID'],
            [
                'program_run_id' => $bootcampRun->id,
                'scheduled_at' => now()->addDays(2),
                'meeting_url' => 'https://meet.google.com/bootcamp-arch-session',
            ]
        );

        $demoBootcampApplication = Application::firstOrCreate(
            ['program_run_id' => $bootcampRun->id, 'student_id' => $demoPortalStudent->id],
            [
                'form_version_id' => $bootcampRun->active_form_version_id,
                'status' => 'accepted',
                'applicant_snapshot_json' => [
                    'full_name' => $demoPortalStudent->full_name,
                    'email' => $demoPortalStudent->email,
                ],
                'answers_json' => [],
                'email_verified_at' => now(),
                'interview_confirmed' => true,
                'reviewed_by' => $admin->id,
                'reviewed_at' => now(),
            ],
        );
        if ($demoBootcampApplication->status === 'accepted') {
            app(BootcampStageProgressionService::class)->enrollAcceptedApplicant(
                $demoBootcampApplication, actorUserId: $admin->id,
            );
        }

        // 5. Demo Sample Certificate for Public Verification
        $demoStudent = Student::firstOrCreate(
            ['email' => 'student.demo@bunyan.team'],
            [
                'full_name' => 'سارة أحمد التميمي',
                'phone' => '+963912345678',
                'telegram_username_cached' => 'sara_tamimi',
            ]
        );

        $demoWorkshopApp = Application::firstOrCreate(
            [
                'program_run_id' => $workshopRun->id,
                'student_id' => $demoStudent->id,
            ],
            [
                'form_version_id' => $workshopRun->active_form_version_id,
                'status' => 'accepted',
                'applicant_snapshot_json' => [
                    'full_name' => $demoStudent->full_name,
                    'email' => $demoStudent->email,
                ],
                'answers_json' => [
                    'q_experience_level' => 'متوسط',
                ],
                'attendance_status' => 'confirmed_present',
                'attendance_confirmed_at' => now()->subDays(2),
                'attendance_evidence_source' => 'manual_moderator_verify',
                'attendance_confirmed_by' => $admin->id,
                'email_verified_at' => now()->subDays(3),
            ]
        );

        Certificate::firstOrCreate(
            ['verification_code' => 'sample'],
            [
                'program_run_id' => $workshopRun->id,
                'student_id' => $demoStudent->id,
                'application_id' => $demoWorkshopApp->id,
                'certificate_type' => 'workshop_attendance',
                'status' => 'active',
                'recipient_name_on_certificate' => $demoStudent->full_name,
                'issued_by' => $admin->id,
                'issued_at' => now()->subDay(),
            ]
        );
    }
}
