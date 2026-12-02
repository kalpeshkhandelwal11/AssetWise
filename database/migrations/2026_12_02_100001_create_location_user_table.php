<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Location (toll plaza / site) isolation, layered on top of company isolation: a user with
 * `all_locations = false` sees only assets — and everything hanging off them — at the
 * locations in `location_user`. See App\Support\CompanyVisibility::locationIds().
 *
 * Defaults to true so nobody loses access on deploy; an admin narrows it on /admin/users.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('users', function (Blueprint $table) {
            $table->boolean('all_locations')->default(true)->after('all_companies');
        });

        Schema::create('location_user', function (Blueprint $table) {
            $table->id();
            $table->foreignId('user_id')->constrained()->cascadeOnDelete();
            $table->foreignId('location_id')->constrained()->cascadeOnDelete();
            $table->timestamps();
            $table->unique(['user_id', 'location_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('location_user');
        Schema::table('users', function (Blueprint $table) {
            $table->dropColumn('all_locations');
        });
    }
};
