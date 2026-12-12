<?php

declare(strict_types=1);

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Certificate;
use App\Models\KnowledgeBaseItem;
use App\Models\Student;
use App\Models\User;
use App\Models\ProgramRun;
use Illuminate\Validation\Rule;
use App\Services\Security\AuditLoggerService;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;

class AdminUserController extends Controller
{
    public function __construct(
        private readonly AuditLoggerService $auditLogger,
    ) {}

    public function index(Request $request): View
    {
        $role = $request->query('role');
        $search = trim((string) $request->query('search', ''));

        $query = User::with(['student', 'mentoredRuns']);

        if ($role === 'admin') {
            $query->whereIn('role', ['admin', 'super_admin']);
        } elseif ($role === 'student') {
            $query->where('role', 'student');
        }

        if ($search !== '') {
            $like = '%'.mb_strtolower($search).'%';
            $query->where(function ($q) use ($search, $like): void {
                $q->where('name', 'like', '%'.$search.'%')
                    ->orWhere('email', 'like', '%'.$search.'%')
                    ->orWhere('email_normalized', 'like', $like);
            });
        }

        $users = $query->orderByDesc('id')->paginate(25)->withQueryString();

        return view('admin.users.index', [
            'users' => $users,
            'currentRole' => $role,
            'search' => $search,
            'bootcamps' => ProgramRun::where('program_type', 'bootcamp')->orderBy('cohort_title')->get(['id', 'cohort_title']),
        ]);
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name' => ['required', 'string', 'max:150'],
            'role' => ['sometimes', 'in:admin,coordinator,mentor'],
            'email' => ['required', 'email', 'max:255'],
            'password' => ['required', 'string', 'min:8', 'max:128'],
        ]);

        $emailNormalized = mb_strtolower(trim($validated['email']));

        if (User::where('email_normalized', $emailNormalized)->exists()) {
            return back()->withInput($request->only('name', 'email', 'role'))->withErrors([
                'email' => 'البريد الإلكتروني مستخدم لحساب آخر بالفعل.',
            ]);
        }

        $user = DB::transaction(function () use ($validated, $emailNormalized): User {
            $role = $validated['role'] ?? 'admin';
            $created = User::create([
                'name' => trim($validated['name']),
                'email' => $emailNormalized,
                'password' => Hash::make($validated['password']),
                'role' => $role === 'admin' ? 'admin' : 'staff',
                'staff_responsibilities' => $role === 'admin' ? null : [$role],
                'is_active' => true,
            ]);

            $this->auditLogger->log(
                actorType: 'user',
                actorId: (int) Auth::id(),
                action: 'user.admin_created',
                targetType: 'user',
                targetId: $created->id,
                newValues: ['email' => $created->email, 'role' => $created->role],
                reason: 'Created new admin user from admin portal',
            );

            return $created;
        });

        return back()->with('success_message', "تمت إضافة الحساب «{$user->name}» بنجاح.");
    }

    public function updateResponsibilities(Request $request, User $user): RedirectResponse
    {
        abort_unless($user->role === 'staff', 404);
        $validated = $request->validate([
            'responsibilities' => ['required', 'array', 'min:1'],
            'responsibilities.*' => ['distinct', 'in:coordinator,mentor'],
            'runs' => ['sometimes', 'array'],
            'runs.*' => ['integer', 'distinct', Rule::exists('program_runs', 'id')->where('program_type', 'bootcamp')],
        ]);

        DB::transaction(function () use ($user, $validated): void {
            $user = User::lockForUpdate()->findOrFail($user->id);
            $responsibilities = $validated['responsibilities'];
            $runs = in_array('mentor', $responsibilities, true) ? ($validated['runs'] ?? []) : [];
            $user->update(['staff_responsibilities' => $responsibilities]);
            $user->mentoredRuns()->sync($runs);
            $this->auditLogger->log(
                actorType: 'user',
                actorId: (int) Auth::id(),
                action: 'user.staff_responsibilities_updated',
                targetType: 'user',
                targetId: $user->id,
                newValues: ['responsibilities' => $responsibilities, 'program_runs' => $runs],
            );
        });

        return back()->with('success_message', 'تم حفظ مسؤوليات الحساب والمعسكرات المسندة.');
    }

    public function toggleActive(User $user): RedirectResponse
    {
        if ($user->id === (int) Auth::id()) {
            return back()->withErrors([
                'user_error' => 'لا يمكنك تعطيل حسابك الحالي المسجّل به.',
            ]);
        }

        $currentlyActive = $user->is_active && $user->deactivated_at === null;
        $newActiveState = ! $currentlyActive;

        DB::transaction(function () use ($user, $currentlyActive, $newActiveState): void {
            $user->forceFill([
                'is_active' => $newActiveState,
                'deactivated_at' => $newActiveState ? null : now(),
            ])->save();

            $this->auditLogger->log(
                actorType: 'user',
                actorId: (int) Auth::id(),
                action: $newActiveState ? 'user.activated' : 'user.deactivated',
                targetType: 'user',
                targetId: $user->id,
                oldValues: ['is_active' => $currentlyActive],
                newValues: ['is_active' => $newActiveState],
                reason: $newActiveState ? 'Reactivated user account' : 'Deactivated user account',
            );
        });

        $statusLabel = $newActiveState ? 'تفعيل' : 'تعطيل';

        return back()->with('success_message', "تم {$statusLabel} حساب «{$user->name}» بنجاح.");
    }

    public function destroy(User $user): RedirectResponse
    {
        if ($user->id === (int) Auth::id()) {
            return back()->withErrors([
                'user_error' => 'لا يمكنك حذف حسابك الحالي المسجّل به.',
            ]);
        }

        $hasProtectedRecords = $user->programs()->exists()
            || $user->formVersions()->exists()
            || Certificate::where('issued_by', $user->id)->exists()
            || KnowledgeBaseItem::where('owner_user_id', $user->id)
                ->orWhere('documented_by', $user->id)
                ->exists();

        if ($hasProtectedRecords) {
            return back()->withErrors([
                'user_error' => 'لا يمكن حذف هذا المستخدم لوجود سجلات أساسية مرتبطة به (مثل برامج أو شهادات أصدرها أو نماذج ومقالات). يُنصح بتعطيل الحساب بدلاً من حذفه.',
            ]);
        }

        $name = $user->name;

        DB::transaction(function () use ($user): void {
            Student::where('user_id', $user->id)->update(['user_id' => null]);

            $this->auditLogger->log(
                actorType: 'user',
                actorId: (int) Auth::id(),
                action: 'user.deleted',
                targetType: 'user',
                targetId: $user->id,
                oldValues: ['email' => $user->email, 'role' => $user->role],
                reason: 'Safe deletion of user without protected core records',
            );

            $user->delete();
        });

        return back()->with('success_message', "تم حذف المستخدم «{$name}» بنجاح.");
    }
}
