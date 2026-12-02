<?php

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Schema;

function rolesMigration(): Migration
{
    return require database_path('migrations/2026_09_15_171312_replace_is_admin_with_roles_on_users_table.php');
}

function insertLegacyUser(string $email, array $extra = []): int
{
    return DB::table('users')->insertGetId(array_merge([
        'name' => 'Legacy User',
        'email' => $email,
        'password' => Hash::make('password'),
        'created_at' => now(),
        'updated_at' => now(),
    ], $extra));
}

test('migration converts is_admin to roles when roles does not exist yet', function () {
    $migration = rolesMigration();
    $migration->down();

    $homeownerId = insertLegacyUser('homeowner@example.com', ['is_admin' => false]);
    $adminId = insertLegacyUser('admin@example.com', ['is_admin' => true]);

    $migration->up();

    expect(Schema::hasColumn('users', 'is_admin'))->toBeFalse();
    expect(Schema::hasColumn('users', 'roles'))->toBeTrue();
    expect(User::findOrFail($homeownerId)->roles->all())->toBe([UserRole::Homeowner]);
    expect(User::findOrFail($adminId)->roles->all())->toBe([UserRole::Admin]);
});

test('migration recovers when nullable roles column already exists alongside is_admin', function () {
    $migration = rolesMigration();
    $migration->down();

    Schema::table('users', function (Blueprint $table) {
        $table->json('roles')->nullable()->after('email_verified_at');
    });

    $homeownerId = insertLegacyUser('homeowner@example.com', ['is_admin' => false, 'roles' => null]);
    $adminId = insertLegacyUser('admin@example.com', ['is_admin' => true, 'roles' => null]);

    $migration->up();

    expect(Schema::hasColumn('users', 'is_admin'))->toBeFalse();
    expect(Schema::hasColumn('users', 'roles'))->toBeTrue();
    expect(User::findOrFail($homeownerId)->roles->all())->toBe([UserRole::Homeowner]);
    expect(User::findOrFail($adminId)->roles->all())->toBe([UserRole::Admin]);
});

test('migration recovers when nullable roles column already exists alongside legacy role column', function () {
    $migration = rolesMigration();
    $migration->down();

    Schema::table('users', function (Blueprint $table) {
        $table->dropColumn('is_admin');
        $table->string('role', 20)->default(UserRole::Homeowner->value)->after('email_verified_at');
        $table->json('roles')->nullable()->after('role');
    });

    $homeownerId = insertLegacyUser('homeowner@example.com', ['role' => UserRole::Homeowner->value, 'roles' => null]);
    $professionalId = insertLegacyUser('pro@example.com', ['role' => UserRole::Professional->value, 'roles' => null]);
    $adminId = insertLegacyUser('admin@example.com', ['role' => UserRole::Admin->value, 'roles' => null]);

    $migration->up();

    expect(Schema::hasColumn('users', 'role'))->toBeFalse();
    expect(Schema::hasColumn('users', 'roles'))->toBeTrue();
    expect(User::findOrFail($homeownerId)->roles->all())->toBe([UserRole::Homeowner]);
    expect(User::findOrFail($professionalId)->roles->all())->toBe([UserRole::Professional]);
    expect(User::findOrFail($adminId)->roles->all())->toBe([UserRole::Admin]);
});

test('migration is idempotent when roles column already exists without legacy columns', function () {
    $admin = User::factory()->admin()->create();
    $professional = User::factory()->professional()->create();

    rolesMigration()->up();

    expect(Schema::hasColumn('users', 'roles'))->toBeTrue();
    expect($admin->fresh()->roles->all())->toBe([UserRole::Admin]);
    expect($professional->fresh()->roles->all())->toBe([UserRole::Professional]);
});
