<?php

namespace Tests\Feature;

use App\Models\Application;
use App\Models\ApplicationDocument;
use App\Models\Course;
use App\Models\CulturalLevel;
use App\Models\DocumentRequirement;
use App\Models\Rank;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PublicTraineeLookupTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->seed();
    }

    public function test_public_portal_shows_trainee_check_card(): void
    {
        $this->get('/')
            ->assertOk()
            ->assertSee('ត្រួតពិនិត្យទិន្ន័យសិក្ខាកាម')
            ->assertSee(route('trainee.check'));
    }

    public function test_trainee_check_login_page_only_requests_id_number(): void
    {
        $this->get('/trainee-check')
            ->assertOk()
            ->assertSee('ត្រួតពិនិត្យទិន្ន័យសិក្ខាកាម')
            ->assertSee('name="id_number"', false)
            ->assertDontSee('name="username"', false)
            ->assertDontSee('name="password"', false);

        $this->get('/trainee-check/profile')
            ->assertRedirect(route('trainee.check'));
    }

    public function test_trainee_can_login_with_id_number_and_view_profile_and_documents(): void
    {
        Storage::fake('local');

        $application = Application::query()->create([
            'khmer_name' => 'សុខ តារា',
            'latin_name' => 'Sok Dara',
            'id_number' => '058999',
            'rank_id' => Rank::query()->value('id'),
            'gender' => 'Male',
            'date_of_birth' => '1995-04-12',
            'date_of_enlistment' => '2015-06-01',
            'position' => 'Officer',
            'unit' => 'Unit 3',
            'course_id' => Course::query()->value('id'),
            'cultural_level_id' => CulturalLevel::query()->value('id'),
            'place_of_birth' => 'Phnom Penh',
            'current_address' => 'Phnom Penh',
            'family_situation' => 'Single',
            'phone_number' => '012999888',
            'status' => 'Approved',
            'admin_notes' => 'ឯកសារគ្រប់គ្រាន់',
            'submitted_at' => now(),
        ]);

        $otherApplication = Application::query()->create([
            'khmer_name' => 'ចាន់ សុភា',
            'latin_name' => 'Chan Sophea',
            'id_number' => '059000',
            'rank_id' => Rank::query()->value('id'),
            'gender' => 'Female',
            'date_of_birth' => '1996-01-01',
            'date_of_enlistment' => '2016-01-01',
            'position' => 'Staff',
            'unit' => 'Unit 4',
            'course_id' => Course::query()->value('id'),
            'cultural_level_id' => CulturalLevel::query()->value('id'),
            'place_of_birth' => 'Kandal',
            'current_address' => 'Kandal',
            'family_situation' => 'Single',
            'phone_number' => '012777666',
            'status' => 'Pending',
            'submitted_at' => now(),
        ]);

        $documentRequirement = DocumentRequirement::query()->where('slug', 'military-photos')->firstOrFail();

        $ownPath = 'applications/test/trainee-photo.jpg';
        $otherPath = 'applications/test/other-photo.jpg';
        Storage::disk('local')->put($ownPath, 'own-photo-content');
        Storage::disk('local')->put($otherPath, 'other-photo-content');

        $ownDocument = ApplicationDocument::query()->create([
            'application_id' => $application->id,
            'document_requirement_id' => $documentRequirement->id,
            'status' => ApplicationDocument::STATUS_HAVE,
            'file_path' => $ownPath,
            'original_name' => 'trainee-photo.jpg',
        ]);

        $otherDocument = ApplicationDocument::query()->create([
            'application_id' => $otherApplication->id,
            'document_requirement_id' => $documentRequirement->id,
            'status' => ApplicationDocument::STATUS_HAVE,
            'file_path' => $otherPath,
            'original_name' => 'other-photo.jpg',
        ]);

        $this->post('/trainee-check', [
            'id_number' => '058999',
        ])->assertRedirect(route('trainee.profile.show'));

        $this->get('/trainee-check')
            ->assertRedirect(route('trainee.profile.show'));

        $this->get('/trainee-check/profile')
            ->assertOk()
            ->assertSee('សុខ តារា')
            ->assertSee('Sok Dara')
            ->assertSee('058999')
            ->assertSee('Unit 3')
            ->assertSee('អនុម័ត')
            ->assertSee('ឯកសារគ្រប់គ្រាន់')
            ->assertSee('trainee-photo.jpg');

        $this->get(route('trainee.profile.avatar'))
            ->assertOk();

        $this->get(route('trainee.profile.documents.show', $ownDocument))
            ->assertOk();

        $this->get(route('trainee.profile.documents.download', $ownDocument))
            ->assertOk();

        $this->get(route('trainee.profile.documents.show', $otherDocument))
            ->assertForbidden();

        $this->post('/trainee-check/logout')
            ->assertRedirect(route('trainee.check'));

        $this->get('/trainee-check/profile')
            ->assertRedirect(route('trainee.check'));
    }

    public function test_trainee_can_login_with_khmer_digits_and_invalid_id_is_rejected(): void
    {
        Application::query()->create([
            'khmer_name' => 'សុខ តារា',
            'latin_name' => 'Sok Dara',
            'id_number' => '058999',
            'rank_id' => Rank::query()->value('id'),
            'gender' => 'Male',
            'date_of_birth' => '1995-04-12',
            'date_of_enlistment' => '2015-06-01',
            'position' => 'Officer',
            'unit' => 'Unit 3',
            'course_id' => Course::query()->value('id'),
            'cultural_level_id' => CulturalLevel::query()->value('id'),
            'place_of_birth' => 'Phnom Penh',
            'current_address' => 'Phnom Penh',
            'family_situation' => 'Single',
            'phone_number' => '012999888',
            'status' => 'Pending',
            'submitted_at' => now(),
        ]);

        $this->post('/trainee-check', [
            'id_number' => 'NON-EXISTENT-999',
        ])->assertSessionHasErrors('id_number');

        $this->post('/trainee-check', [
            'id_number' => '',
        ])->assertSessionHasErrors('id_number');

        $this->post('/trainee-check', [
            'id_number' => '០៥៨៩៩៩',
        ])->assertRedirect(route('trainee.profile.show'));

        $this->get('/trainee-check/profile')
            ->assertOk()
            ->assertSee('សុខ តារា');
    }
}
