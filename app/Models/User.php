<?php

namespace App\Models;

// use Illuminate\Contracts\Auth\MustVerifyEmail;
use Database\Factories\UserFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Foundation\Auth\User as Authenticatable;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    /** @use HasFactory<UserFactory> */
    use HasFactory, Notifiable;

    /**
     * The attributes that are mass assignable.
     *
     * @var list<string>
     */
    protected $fillable = [
        'name',
        'email',
        'password',
        'is_admin',
        'role',
        'permissions',
    ];

    /**
     * The attributes that should be hidden for serialization.
     *
     * @var list<string>
     */
    protected $hidden = [
        'password',
        'remember_token',
    ];

    /**
     * Get the attributes that should be cast.
     *
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'is_admin' => 'boolean',
            'password' => 'hashed',
            'permissions' => 'array',
        ];
    }

    /**
     * Permission modules that can be granted to non-super-admin users.
     *
     * @var list<string>
     */
    public const PERMISSION_MODULES = [
        'dashboard',
        'reports',
        'applications',
        'documents',
        'courses',
        'ranks',
        'levels',
        'items',
        'design-template',
        'course-template',
        'staff-team',
        'staff-management',
        'staff-team-documents',
        'staff-team-ranks',
        'test-taking-staff',
        'test-taking-staff-template',
        'test-taking-staff-ranks',
        'test-taking-staff-documents',
        'register-staff',
        'users',
        'profile',
    ];

    /**
     * @var list<string>
     */
    public const PERMISSION_ACTIONS = ['create', 'read', 'update', 'delete'];

    public static function isKnownPermission(string $permission): bool
    {
        [$module, $action] = array_pad(explode('.', $permission, 2), 2, '');

        return in_array($module, self::PERMISSION_MODULES, true)
            && in_array($action, self::PERMISSION_ACTIONS, true);
    }

    public function isAdmin(): bool
    {
        return $this->hasAdminAccess();
    }

    public function isSuperAdmin(): bool
    {
        return (bool) $this->is_admin;
    }

    public function hasAdminAccess(): bool
    {
        return $this->isSuperAdmin() || ! empty($this->permissions);
    }

    public function hasPermission(string $permission): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        return in_array($permission, $this->permissions ?? [], true);
    }

    public function hasAnyPermission(): bool
    {
        return ! empty($this->permissions);
    }

    public function canAccessSection(string $section): bool
    {
        if ($this->isSuperAdmin()) {
            return true;
        }

        if ($section === 'profile') {
            return true;
        }

        $sectionPermissionMap = [
            'overview' => 'dashboard.read',
            'reports' => 'reports.read',
            'applications' => 'applications.read',
            'registration-form' => 'applications.read',
            'courses' => 'courses.read',
            'ranks' => 'ranks.read',
            'levels' => 'levels.read',
            'documents' => 'documents.read',
            'items' => 'items.read',
            'design-template' => 'design-template.read',
            'telegram-contact' => 'design-template.read',
            'staff-team-template' => 'design-template.read',
            'course-template' => 'course-template.read',
            'staff-team' => 'staff-team.read',
            'staff-management' => 'staff-management.read',
            'staff-team-documents' => 'staff-team-documents.read',
            'staff-team-ranks' => 'staff-team-ranks.read',
            'test-taking-staff' => 'test-taking-staff.read',
            'test-taking-staff-template' => 'test-taking-staff-template.read',
            'test-taking-staff-ranks' => 'test-taking-staff-ranks.read',
            'test-taking-staff-documents' => 'test-taking-staff-documents.read',
            'register-staff' => 'register-staff.read',
            'users' => 'users.read',
            'portal-content' => 'design-template.read',
        ];

        $permission = $sectionPermissionMap[$section] ?? null;

        if (! $permission) {
            return false;
        }

        return $this->hasPermission($permission);
    }

    public function canDo(string $module, string $action): bool
    {
        return $this->hasPermission($module . '.' . $action);
    }
}
