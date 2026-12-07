<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('portal_contents', function (Blueprint $table): void {
            $table->boolean('telegram_contact_enabled')->default(true);
            $table->string('telegram_contact_url', 255)->nullable();
            $table->string('telegram_contact_label', 255)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('portal_contents', function (Blueprint $table): void {
            $table->dropColumn(['telegram_contact_enabled', 'telegram_contact_url', 'telegram_contact_label']);
        });
    }
};
