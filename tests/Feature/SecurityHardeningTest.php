<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Course;
use App\Models\CulturalLevel;
use App\Models\DocumentRequirement;
use App\Models\PortalContent;
use App\Models\Rank;
use App\Models\User;
use App\Support\UploadStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class SecurityHardeningTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    private function delegatedUser(array $permissions, string $email = 'delegate@example.test'): User
    {
        return User::query()->create([
            'name' => 'Delegate '.$email,
            'email' => $email,
            'password' => 'Delegate-Pass-1!',
            'is_admin' => false,
            'role' => 'Management',
            'permissions' => $permissions,
        ]);
    }

    private function createApplicationWithDocument(): ApplicationDocument
    {
        $application = Application::query()->create([
            'khmer_name' => 'សុខ សាន្ត',
            'latin_name' => 'Sok San',
            'id_number' => '123456',
            'rank_id' => Rank::query()->firstOrFail()->id,
            'date_of_birth' => '1995-01-01',
            'date_of_enlistment' => '2015-01-01',
            'position' => 'Officer',
            'unit' => 'Unit 1',
            'course_id' => Course::query()->firstOrFail()->id,
            'cultural_level_id' => CulturalLevel::query()->firstOrFail()->id,
            'place_of_birth' => 'Phnom Penh',
            'current_address' => 'Phnom Penh',
            'family_situation' => 'Single',
            'phone_number' => '012345678',
            'status' => 'Pending',
            'submitted_at' => now(),
        ]);

        return $application->applicationDocuments()->create([
            'document_requirement_id' => DocumentRequirement::query()->firstOrFail()->id,
            'status' => ApplicationDocument::STATUS_HAVE,
            'file_path' => 'applications/test/doc.pdf',
            'original_name' => 'doc.pdf',
        ]);
    }

    public function test_seeder_does_not_create_hardcoded_admin_accounts(): void
    {
        $this->assertSame(0, User::query()->count());
    }

    public function test_seeder_does_not_overwrite_customised_portal_content(): void
    {
        PortalContent::query()->firstOrFail()->update(['title' => 'Custom Title']);

        $this->seed();

        $this->assertSame('Custom Title', PortalContent::query()->firstOrFail()->title);
    }

    public function test_read_only_documents_permission_cannot_delete_documents(): void
    {
        Storage::fake('local');
        $document = $this->createApplicationWithDocument();
        $user = $this->delegatedUser(['documents.read']);

        $this->actingAs($user)
            ->deleteJson('/admin/applications/'.$document->application_id.'/documents/'.$document->id)
            ->assertForbidden();

        $this->assertDatabaseHas('application_documents', ['id' => $document->id]);
    }

    public function test_documents_delete_permission_can_delete_documents(): void
    {
        Storage::fake('local');
        $document = $this->createApplicationWithDocument();
        $user = $this->delegatedUser(['documents.read', 'documents.delete']);

        $this->actingAs($user)
            ->delete('/admin/applications/'.$document->application_id.'/documents/'.$document->id)
            ->assertRedirect();

        $this->assertDatabaseMissing('application_documents', ['id' => $document->id]);
    }

    public function test_delegated_user_manager_cannot_create_super_admin_or_grant_foreign_permissions(): void
    {
        $actor = $this->delegatedUser(['users.read', 'users.create', 'applications.read']);

        $this->actingAs($actor)
            ->post('/admin/users', [
                'name' => 'Escalated',
                'email' => 'escalated@example.test',
                'password' => 'Escalated-Pass-1!',
                'password_confirmation' => 'Escalated-Pass-1!',
                'role' => 'Management',
                'is_admin' => '1',
                'permissions' => ['applications.read', 'applications.delete', 'users.delete', 'made.up'],
            ])
            ->assertRedirect();

        $created = User::query()->where('email', 'escalated@example.test')->firstOrFail();

        $this->assertFalse($created->is_admin);
        $this->assertSame(['applications.read'], $created->permissions);
    }

    public function test_delegated_user_manager_cannot_modify_or_delete_super_admin(): void
    {
        $this->seedTestAdmins();
        $superAdmin = User::query()->where('email', self::TEST_ADMIN_EMAIL)->firstOrFail();
        $actor = $this->delegatedUser(['users.read', 'users.update', 'users.delete']);

        $this->actingAs($actor)
            ->putJson('/admin/users/'.$superAdmin->id, [
                'name' => 'Hijacked',
                'email' => 'hijacked@example.test',
                'password' => 'Hijacked-Pass-1!',
                'password_confirmation' => 'Hijacked-Pass-1!',
            ])
            ->assertForbidden();

        $this->actingAs($actor)
            ->deleteJson('/admin/users/'.$superAdmin->id)
            ->assertForbidden();

        $superAdmin->refresh();
        $this->assertSame(self::TEST_ADMIN_EMAIL, $superAdmin->email);
        $this->assertTrue(Hash::check(self::TEST_ADMIN_PASSWORD, $superAdmin->password));
    }

    public function test_delegated_user_manager_cannot_promote_to_super_admin(): void
    {
        $actor = $this->delegatedUser(['users.read', 'users.update']);

        $this->actingAs($actor)
            ->putJson('/admin/users/'.$actor->id, [
                'name' => $actor->name,
                'email' => $actor->email,
                'is_admin' => true,
            ])
            ->assertOk();

        $this->assertFalse($actor->fresh()->is_admin);
    }

    public function test_admin_login_by_ambiguous_display_name_is_rejected(): void
    {
        foreach (['one@example.test', 'two@example.test'] as $email) {
            User::query()->create([
                'name' => 'Shared Name',
                'email' => $email,
                'password' => 'Shared-Pass-1!',
                'is_admin' => true,
                'role' => 'Management',
            ]);
        }

        $this->postJson('/admin/login', ['login' => 'Shared Name', 'password' => 'Shared-Pass-1!'])
            ->assertStatus(422);

        $this->postJson('/admin/login', ['login' => 'two@example.test', 'password' => 'Shared-Pass-1!'])
            ->assertOk();
    }

    public function test_id_number_logins_are_rate_limited_per_ip_against_enumeration(): void
    {
        foreach (['/staff/login', '/trainee-check'] as $endpoint) {
            for ($i = 1; $i <= 10; $i++) {
                $this->post($endpoint, ['id_number' => sprintf('9%05d', $i)])
                    ->assertStatus(302);
            }

            $this->post($endpoint, ['id_number' => '911111'])
                ->assertStatus(429);
        }
    }

    public function test_stored_extension_comes_from_content_not_client_name(): void
    {
        // A real PNG on disk named "evil.php": the extension must come from content sniffing.
        $tempPath = tempnam(sys_get_temp_dir(), 'png');
        $image = imagecreatetruecolor(2, 2);
        imagepng($image, $tempPath);
        imagedestroy($image);

        $disguised = new UploadedFile($tempPath, 'evil.php', null, null, true);
        $this->assertSame('png', UploadStorage::safeExtension($disguised));
        @unlink($tempPath);

        $plain = UploadedFile::fake()->create('notes.phtml', 1, 'application/x-httpd-php');
        $this->assertNotContains(UploadStorage::safeExtension($plain), ['php', 'phtml']);
    }
}
