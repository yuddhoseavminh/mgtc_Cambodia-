<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Course;
use App\Models\CulturalLevel;
use App\Models\DocumentRequirement;
use App\Models\Rank;
use App\Models\User;
use App\Support\UploadStorage;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;
use ZipArchive;

class AdminDocumentZipTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    private function adminWith(array $permissions): User
    {
        return User::query()->create([
            'name' => 'Delegate',
            'email' => 'delegate@example.test',
            'password' => 'Delegate-Pass-1!',
            'is_admin' => false,
            'role' => 'Management',
            'permissions' => $permissions,
        ]);
    }

    private function makeTraineeApplication(): Application
    {
        return Application::query()->create([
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
    }

    public function test_admin_can_download_all_documents_as_zip_grouped_by_requirement(): void
    {
        $disk = Storage::fake(UploadStorage::diskName());
        $application = $this->makeTraineeApplication();
        [$first, $second] = DocumentRequirement::query()->ordered()->take(2)->get()->all();

        $files = [
            [$first, 'applications/t/a.pdf', 'certificate.pdf', 'AAA'],
            [$first, 'applications/t/b.pdf', 'certificate.pdf', 'BBB'], // same name -> renamed
            [$second, 'applications/t/c.jpg', 'photo.jpg', 'CCC'],
        ];

        foreach ($files as [$requirement, $path, $name, $contents]) {
            $disk->put($path, $contents);
            $application->applicationDocuments()->create([
                'document_requirement_id' => $requirement->id,
                'status' => ApplicationDocument::STATUS_HAVE,
                'file_path' => $path,
                'original_name' => $name,
            ]);
        }

        // A record whose file is missing on disk is skipped, not a failure.
        $application->applicationDocuments()->create([
            'document_requirement_id' => $second->id,
            'status' => ApplicationDocument::STATUS_HAVE,
            'file_path' => 'applications/t/missing.pdf',
            'original_name' => 'missing.pdf',
        ]);

        $admin = $this->adminWith(['applications.read', 'documents.read']);

        $this->actingAs($admin)
            ->get(route('admin.applications.show', $application))
            ->assertOk()
            ->assertSee(route('admin.documents.download-all', $application), false);

        $response = $this->actingAs($admin)
            ->get(route('admin.documents.download-all', $application))
            ->assertOk()
            ->assertDownload('123456-Sok San.zip');

        $zip = new ZipArchive();
        $this->assertTrue($zip->open($response->baseResponse->getFile()->getPathname()));

        $entries = [];
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entries[$zip->getNameIndex($i)] = $zip->getFromIndex($i);
        }
        $zip->close();

        $firstFolder = $first->name_kh ?: $first->name_en;
        $secondFolder = $second->name_kh ?: $second->name_en;

        $this->assertSame([
            $firstFolder.'/certificate.pdf' => 'AAA',
            $firstFolder.'/certificate (2).pdf' => 'BBB',
            $secondFolder.'/photo.jpg' => 'CCC',
        ], $entries);
    }

    public function test_download_all_requires_documents_permission(): void
    {
        Storage::fake(UploadStorage::diskName());
        $application = $this->makeTraineeApplication();

        $this->actingAs($this->adminWith(['applications.read']))
            ->get(route('admin.documents.download-all', $application))
            ->assertRedirect(route('admin.home', ['section' => 'profile']));
    }
}
