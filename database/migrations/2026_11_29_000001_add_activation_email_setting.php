<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::table('platform_security_settings', function (Blueprint $table): void {
            $table->boolean('activation_email_enabled')->default(false)->after('allow_license_reassignment');
        });
    }

    public function down(): void
    {
        Schema::table('platform_security_settings', function (Blueprint $table): void {
            $table->dropColumn('activation_email_enabled');
        });
    }
};
