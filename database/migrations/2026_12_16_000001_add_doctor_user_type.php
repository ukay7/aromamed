<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

return new class extends Migration
{
    /**
     * Gives every existing branch a "Doctor" user type with the same access as its practitioners.
     * New branches get it from BranchProvisioner.
     */
    public function up(): void
    {
        foreach (DB::table('roles')->where('name', 'Practitioner')->get() as $practitioner) {
            if (DB::table('roles')->where('branch_id', $practitioner->branch_id)->where('name', 'Doctor')->exists()) {
                continue;
            }
            $doctorId = DB::table('roles')->insertGetId([
                'branch_id' => $practitioner->branch_id, 'name' => 'Doctor', 'description' => str_replace('Practitioner', 'Doctor', (string) $practitioner->description),
                'is_owner' => false, 'created_at' => now(), 'updated_at' => now(),
            ]);
            $permissions = DB::table('permission_role')->where('role_id', $practitioner->id)->pluck('permission_id');
            DB::table('permission_role')->insert($permissions->map(fn (int $id): array => ['role_id' => $doctorId, 'permission_id' => $id])->all());
        }
    }

    /** Doctors may already have logins, so the user type is kept when rolling back. */
    public function down(): void {}
};
