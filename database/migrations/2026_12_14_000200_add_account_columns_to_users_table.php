<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * SPEC §7.2: phone (E.164, unik bila ada), 2FA TOTP (kolom MFA Filament, terenkripsi),
     * last_login_at, locale, paksa ganti sandi, pembuat, soft delete.
     */
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->string('phone', 20)->nullable()->unique()->after('email');
            $table->text('app_authentication_secret')->nullable()->after('password');
            $table->text('app_authentication_recovery_codes')->nullable()->after('app_authentication_secret');
            $table->boolean('wajib_ganti_sandi')->default(false)->after('status');
            $table->timestamp('last_login_at')->nullable()->after('wajib_ganti_sandi');
            $table->string('locale', 10)->default('id')->after('last_login_at');
            $table->foreignId('created_by')->nullable()->constrained('users')->nullOnDelete();
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->softDeletes();
        });
    }

    public function down(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->dropForeign(['created_by']);
            $table->dropForeign(['updated_by']);
            $table->dropUnique(['phone']);
            $table->dropColumn([
                'phone', 'app_authentication_secret', 'app_authentication_recovery_codes',
                'wajib_ganti_sandi', 'last_login_at', 'locale', 'created_by', 'updated_by', 'deleted_at',
            ]);
        });
    }
};
