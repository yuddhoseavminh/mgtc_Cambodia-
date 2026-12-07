<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

class PortalContent extends Model
{
    use HasFactory;

    protected $fillable = [
        'badge',
        'title',
        'description',
        'banner_image_path',
        'banner_image_original_name',
        'feature_one_title',
        'feature_one_description',
        'feature_two_title',
        'feature_two_description',
        'feature_three_title',
        'feature_three_description',
        'course_page_title',
        'course_page_subtitle',
        'course_page_description',
        'course_page_banner_image_path',
        'course_page_banner_image_original_name',
        'test_taking_staff_page_title',
        'test_taking_staff_page_subtitle',
        'test_taking_staff_page_description',
        'test_taking_staff_page_banner_image_path',
        'test_taking_staff_page_banner_image_original_name',
        'staff_logo_path',
        'staff_logo_original_name',
        'staff_title',
        'staff_subtitle',
        'telegram_contact_enabled',
        'telegram_contact_url',
        'telegram_contact_label',
    ];

    public const DEFAULT_TELEGRAM_CONTACT_URL = 'https://t.me/Seavminh17';

    public const DEFAULT_TELEGRAM_CONTACT_LABEL = 'ទំនាក់ទំនងមកក្រុមរដ្ឋបាល (Telegram)';

    protected function casts(): array
    {
        return [
            'telegram_contact_enabled' => 'boolean',
        ];
    }

    /**
     * Telegram contact button shown on the login pages, or null when hidden.
     *
     * @return array{url: string, label: string}|null
     */
    public static function telegramContact(): ?array
    {
        $content = static::query()->first();

        if ($content && $content->telegram_contact_enabled === false) {
            return null;
        }

        return [
            'url' => static::normalizeTelegramUrl((string) ($content?->telegram_contact_url ?? ''))
                ?? self::DEFAULT_TELEGRAM_CONTACT_URL,
            'label' => trim((string) ($content?->telegram_contact_label ?? '')) ?: self::DEFAULT_TELEGRAM_CONTACT_LABEL,
        ];
    }

    /**
     * Accepts "@username", "username", "t.me/username" or a full https link.
     */
    public static function normalizeTelegramUrl(string $value): ?string
    {
        $value = trim($value);

        if ($value === '') {
            return null;
        }

        if (preg_match('/^@?([A-Za-z0-9_]{4,64})$/', $value, $matches)) {
            return 'https://t.me/'.$matches[1];
        }

        if (preg_match('#^(?:https?://)?(?:www\.)?(t\.me|telegram\.me)/(.+)$#i', $value, $matches)) {
            return 'https://t.me/'.$matches[2];
        }

        if (preg_match('#^https://#i', $value) && filter_var($value, FILTER_VALIDATE_URL)) {
            return $value;
        }

        return null;
    }

    /**
     * @return array<string, string>
     */
    public static function defaultAttributes(): array
    {
        return [
            'badge' => '',
            'title' => '',
            'description' => '',
            'feature_one_title' => '',
            'feature_one_description' => '',
            'feature_two_title' => '',
            'feature_two_description' => '',
            'feature_three_title' => '',
            'feature_three_description' => '',
            'course_page_title' => '',
            'course_page_subtitle' => '',
            'course_page_description' => '',
            'test_taking_staff_page_title' => '',
            'test_taking_staff_page_subtitle' => '',
            'test_taking_staff_page_description' => '',
            'staff_title' => '',
            'staff_subtitle' => '',
        ];
    }

    public static function firstOrCreateDefault(): self
    {
        return static::query()->first() ?? static::query()->create(static::defaultAttributes());
    }
}
