<?php

use App\Enums\UserRole;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        if (! Schema::hasColumn('users', 'roles')) {
            Schema::table('users', function (Blueprint $table) {
                // An account holds any number of roles; a JSON list keeps them on
                // the row, since a role is an enum case rather than a record.
                $table->json('roles')->nullable()->after('email_verified_at');
            });
        }

        if (Schema::hasColumn('users', 'is_admin')) {
            DB::table('users')
                ->whereNull('roles')
                ->where('is_admin', false)
                ->update(['roles' => json_encode([UserRole::Homeowner->value])]);
            DB::table('users')
                ->whereNull('roles')
                ->where('is_admin', true)
                ->update(['roles' => json_encode([UserRole::Admin->value])]);
        }

        if (Schema::hasColumn('users', 'role')) {
            foreach (UserRole::cases() as $role) {
                DB::table('users')
                    ->whereNull('roles')
                    ->where('role', $role->value)
                    ->update(['roles' => json_encode([$role->value])]);
            }
        }

        DB::table('users')
            ->whereNull('roles')
            ->update(['roles' => json_encode([UserRole::Homeowner->value])]);

        Schema::table('users', function (Blueprint $table) {
            $table->json('roles')->nullable(false)->change();

            $columnsToDrop = array_values(array_filter(
                ['is_admin', 'role'],
                fn (string $column): bool => Schema::hasColumn('users', $column),
            ));

            if ($columnsToDrop !== []) {
                $table->dropColumn($columnsToDrop);
            }
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        if (! Schema::hasColumn('users', 'is_admin')) {
            Schema::table('users', function (Blueprint $table) {
                $table->boolean('is_admin')->default(false)->after('email_verified_at');
            });
        }

        if (Schema::hasColumn('users', 'roles')) {
            DB::table('users')->whereJsonContains('roles', UserRole::Admin->value)->update(['is_admin' => true]);

            Schema::table('users', function (Blueprint $table) {
                $table->dropColumn('roles');
            });
        }
    }
};
