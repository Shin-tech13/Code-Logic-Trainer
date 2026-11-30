<?php

namespace App\Models;

use App\Exceptions\FinalSuperAdminException;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    public const ROLE_STUDENT = 'student';

    public const ROLE_PROFESSOR = 'professor';

    public const ROLE_ADMIN = 'admin';

    public const ROLE_SUPER_ADMIN = 'super_admin';

    public const ROLES = [
        self::ROLE_STUDENT,
        self::ROLE_PROFESSOR,
        self::ROLE_ADMIN,
        self::ROLE_SUPER_ADMIN,
    ];

    public const ADMIN_ASSIGNABLE_ROLES = [
        self::ROLE_STUDENT,
        self::ROLE_PROFESSOR,
    ];

    public const GOVERNANCE_ASSIGNABLE_ROLES = [
        self::ROLE_STUDENT,
        self::ROLE_PROFESSOR,
        self::ROLE_ADMIN,
    ];

    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    protected $attributes = [
        'role' => self::ROLE_STUDENT,
        'account_status' => 'approved',
        'is_whitelisted' => false,
        'must_change_password' => false,
    ];

    protected static function booted(): void
    {
        static::saving(function (self $user): void {
            $user->guardFinalActiveSuperAdmin();
        });

        static::deleting(function (self $user): void {
            $user->guardFinalActiveSuperAdmin(deleting: true);
        });
    }

    /** @var list<string> */
    protected $fillable = [
        'name',
        'email',
        'personal_email',
        'password',
        'age',
        'year_level',
        'student_id',
    ];

    /** @var list<string> */
    protected $hidden = [
        'password',
        'remember_token',
        'personal_email',
    ];

    /** @return array<string, string> */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
            'is_whitelisted' => 'boolean',
            'must_change_password' => 'boolean',
            'approved_at' => 'datetime',
            'age' => 'integer',
            'node_balance' => 'integer',
            'quiz_streak' => 'integer',
            'last_quiz_completed_on' => 'date',
            'badges' => 'array',
        ];
    }

    public function isSuperAdmin(): bool
    {
        return $this->role === self::ROLE_SUPER_ADMIN;
    }

    public function isProfessor(): bool
    {
        return $this->role === self::ROLE_PROFESSOR;
    }

    public function isAdmin(): bool
    {
        return $this->role === self::ROLE_ADMIN;
    }

    public function isStaffAdmin(): bool
    {
        return $this->isAdmin() || $this->isSuperAdmin();
    }

    public function canManageUser(self $target): bool
    {
        if ($this->is($target)) {
            return false;
        }

        return $this->isSuperAdmin()
            || ($this->isAdmin() && ! $target->isSuperAdmin());
    }

    public function isStudent(): bool
    {
        return $this->role === self::ROLE_STUDENT;
    }

    public function isApproved(): bool
    {
        return $this->account_status === 'approved';
    }

    public function routeNotificationForMail($notification = null): ?string
    {
        return $this->personal_email;
    }

    public function createdBy()
    {
        return $this->belongsTo(self::class, 'created_by_user_id');
    }

    public function createdUsers()
    {
        return $this->hasMany(self::class, 'created_by_user_id');
    }

    public function classrooms()
    {
        return $this->hasMany(Classroom::class, 'professor_id');
    }

    public function enrolledClassrooms()
    {
        return $this->belongsToMany(Classroom::class, 'classroom_student', 'student_id', 'classroom_id')
            ->withTimestamps();
    }

    public function whitelistedStudents()
    {
        return $this->hasMany(WhitelistedStudent::class, 'professor_id');
    }

    public function quizzes()
    {
        return $this->hasMany(Quiz::class, 'professor_id');
    }

    public function hostedQuizSessions()
    {
        return $this->hasMany(QuizSession::class, 'professor_id');
    }

    public function sessionParticipants()
    {
        return $this->hasMany(SessionParticipant::class, 'student_id');
    }

    private function guardFinalActiveSuperAdmin(bool $deleting = false): void
    {
        $wasActiveSuperAdmin = $this->exists
            && $this->getRawOriginal('role') === self::ROLE_SUPER_ADMIN
            && $this->getRawOriginal('account_status') === 'approved';

        if (! $wasActiveSuperAdmin) {
            return;
        }

        $willRemainActive = ! $deleting
            && $this->role === self::ROLE_SUPER_ADMIN
            && $this->account_status === 'approved';

        if ($willRemainActive) {
            return;
        }

        $anotherActiveSuperAdminExists = self::query()
            ->where('role', self::ROLE_SUPER_ADMIN)
            ->where('account_status', 'approved')
            ->where('id', '!=', $this->getKey())
            ->exists();

        if (! $anotherActiveSuperAdminExists) {
            throw new FinalSuperAdminException;
        }
    }
}
