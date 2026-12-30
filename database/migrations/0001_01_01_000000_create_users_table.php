<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        Schema::create('users', function (Blueprint $table) {
            $table->id();
            $table->string('name');
            $table->string('email')->unique();
            $table->timestamp('email_verified_at')->nullable();
            // Null for people who come from single sign-on: they have no password here.
            $table->string('password')->nullable();
            $table->string('oidc_subject')->nullable()->unique();
            $table->string('role', 20)->default('viewer');
            $table->string('locale', 5)->nullable();
            $table->boolean('is_active')->default(true);
            $table->unsignedSmallInteger('failed_logins')->default(0);
            $table->timestamp('locked_until')->nullable();
            $table->timestamp('last_login_at')->nullable();
            $table->rememberToken();
            // Added by the suite demo (App\Demo\SuiteDemo) and removed with it.
            $table->boolean('demo')->default(false)->index();
            $table->timestamps();
        });

        Schema::create('sessions', function (Blueprint $table) {
            $table->string('id')->primary();
            $table->foreignId('user_id')->nullable()->index();
            $table->string('ip_address', 45)->nullable();
            $table->text('user_agent')->nullable();
            $table->longText('payload');
            $table->integer('last_activity')->index();
        });

        // The sessions that came from single sign-on, for the provider's sign-out notices (App\Oidc\SignOnSessions).
        Schema::create('sign_on_sessions', function (Blueprint $table) {
            $table->string('id', 40)->primary();
            $table->string('sid')->nullable()->index();
            $table->string('subject')->index();
            $table->integer('last_activity')->index();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('sign_on_sessions');
        Schema::dropIfExists('sessions');
        Schema::dropIfExists('users');
    }
};
