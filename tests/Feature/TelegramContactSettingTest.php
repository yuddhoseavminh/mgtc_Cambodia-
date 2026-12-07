<?php

namespace Tests\Feature;

use App\Models\PortalContent;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TelegramContactSettingTest extends TestCase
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

    public function test_login_pages_use_default_telegram_link_before_admin_changes_it(): void
    {
        $this->get('/trainee-check')
            ->assertOk()
            ->assertSee(PortalContent::DEFAULT_TELEGRAM_CONTACT_URL, false)
            ->assertSee(PortalContent::DEFAULT_TELEGRAM_CONTACT_LABEL);
    }

    public function test_admin_can_customise_telegram_contact_button(): void
    {
        $admin = $this->adminWith(['design-template.read', 'design-template.update']);

        $this->actingAs($admin)
            ->get(route('admin.home', ['section' => 'telegram-contact']))
            ->assertOk()
            ->assertSee('ទំនាក់ទំនង Telegram')
            ->assertSee(route('admin.home', ['section' => 'telegram-contact']), false)
            ->assertSee(route('admin.portal-content.telegram-contact.update'), false);

        $this->actingAs($admin)
            ->get(route('admin.home', ['section' => 'design-template']))
            ->assertOk()
            ->assertDontSee(route('admin.portal-content.telegram-contact.update'), false);

        $this->actingAs($admin)
            ->put(route('admin.portal-content.telegram-contact.update'), [
                'telegram_contact_enabled' => '1',
                'telegram_contact_url' => '@MgtcSupport',
                'telegram_contact_label' => 'សួរក្រុមរដ្ឋបាល',
            ])
            ->assertRedirect(route('admin.home', ['section' => 'telegram-contact']).'#telegram-contact')
            ->assertSessionHas('telegram_contact_status');

        $content = PortalContent::query()->firstOrFail();
        $this->assertSame('https://t.me/MgtcSupport', $content->telegram_contact_url);
        $this->assertSame('សួរក្រុមរដ្ឋបាល', $content->telegram_contact_label);

        auth()->logout();

        $this->get('/trainee-check')
            ->assertOk()
            ->assertSee('https://t.me/MgtcSupport', false)
            ->assertSee('សួរក្រុមរដ្ឋបាល')
            ->assertDontSee('Seavminh17', false);

        $this->get(route('staff.login'))
            ->assertOk()
            ->assertSee('https://t.me/MgtcSupport', false);
    }

    public function test_admin_can_hide_telegram_button(): void
    {
        $admin = $this->adminWith(['design-template.read', 'design-template.update']);

        $this->actingAs($admin)
            ->put(route('admin.portal-content.telegram-contact.update'), [
                'telegram_contact_enabled' => '0',
                'telegram_contact_url' => '',
                'telegram_contact_label' => '',
            ])
            ->assertSessionHasNoErrors();

        auth()->logout();

        $this->get('/trainee-check')
            ->assertOk()
            ->assertDontSee('alt="Telegram Logo"', false);
    }

    public function test_invalid_link_is_rejected(): void
    {
        $admin = $this->adminWith(['design-template.read', 'design-template.update']);

        $this->actingAs($admin)
            ->put(route('admin.portal-content.telegram-contact.update'), [
                'telegram_contact_enabled' => '1',
                'telegram_contact_url' => 'javascript:alert(1)',
            ])
            ->assertSessionHasErrors('telegram_contact_url');
    }

    public function test_telegram_url_formats_are_normalised(): void
    {
        $this->assertSame('https://t.me/abc_def', PortalContent::normalizeTelegramUrl('@abc_def'));
        $this->assertSame('https://t.me/abc_def', PortalContent::normalizeTelegramUrl('abc_def'));
        $this->assertSame('https://t.me/abc_def', PortalContent::normalizeTelegramUrl('t.me/abc_def'));
        $this->assertSame('https://t.me/abc_def', PortalContent::normalizeTelegramUrl('http://telegram.me/abc_def'));
        $this->assertSame('https://t.me/+AbCdEf123', PortalContent::normalizeTelegramUrl('https://t.me/+AbCdEf123'));
        $this->assertNull(PortalContent::normalizeTelegramUrl('javascript:alert(1)'));
        $this->assertNull(PortalContent::normalizeTelegramUrl(''));
    }

    public function test_sidebar_item_hidden_without_design_template_permission(): void
    {
        $this->actingAs($this->adminWith(['applications.read']))
            ->get(route('admin.home', ['section' => 'applications']))
            ->assertOk()
            ->assertDontSee(route('admin.home', ['section' => 'telegram-contact']), false);
    }

    public function test_update_requires_design_template_permission(): void
    {
        $this->actingAs($this->adminWith(['applications.read']))
            ->put(route('admin.portal-content.telegram-contact.update'), [
                'telegram_contact_enabled' => '1',
                'telegram_contact_url' => '@hacker',
            ])
            ->assertForbidden();

        $this->assertNotSame('https://t.me/hacker', PortalContent::query()->first()?->telegram_contact_url);
    }
}
