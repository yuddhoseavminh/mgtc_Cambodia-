<?php

namespace Tests;

use App\Models\User;
use Illuminate\Foundation\Testing\TestCase as BaseTestCase;

abstract class TestCase extends BaseTestCase
{
    public const TEST_ADMIN_EMAIL = 'admin@example.test';

    public const TEST_ADMIN_PASSWORD = 'Test-Admin-Pass-1!';

    public const TEST_NAMED_ADMIN_NAME = 'Geography Training Center';

    public const TEST_NAMED_ADMIN_EMAIL = 'geography.training.center@example.test';

    public const TEST_NAMED_ADMIN_PASSWORD = 'Test-Named-Pass-2!';

    /**
     * Test-only super-admin accounts. Production admins come from env vars.
     */
    protected function seedTestAdmins(): void
    {
        User::query()->create([
            'name' => 'System Administrator',
            'email' => self::TEST_ADMIN_EMAIL,
            'password' => self::TEST_ADMIN_PASSWORD,
            'is_admin' => true,
            'role' => 'Management',
        ]);

        User::query()->create([
            'name' => self::TEST_NAMED_ADMIN_NAME,
            'email' => self::TEST_NAMED_ADMIN_EMAIL,
            'password' => self::TEST_NAMED_ADMIN_PASSWORD,
            'is_admin' => true,
            'role' => 'Management',
        ]);
    }
}
