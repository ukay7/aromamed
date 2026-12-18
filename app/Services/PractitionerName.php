<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;

/**
 * How a practitioner is shown to clients: their user type, and "Dr." in front of a doctor's name
 * unless the name already starts with it.
 */
class PractitionerName
{
    public const DOCTOR = 'Doctor';

    /** The user type of the account behind a practitioner, or null for a practitioner without an account. */
    public static function role(object $staff): ?string
    {
        if (! $staff->user_id) {
            return null;
        }

        return DB::table('branch_user')->join('roles', 'roles.id', '=', 'branch_user.role_id')
            ->where('branch_user.user_id', $staff->user_id)->where('branch_user.branch_id', $staff->branch_id)->value('roles.name');
    }

    public static function display(object $staff, ?string $role = null): string
    {
        $role ??= self::role($staff);
        $titled = preg_match('/^dr\b\.?/i', ltrim($staff->name)) === 1;

        return $role === self::DOCTOR && ! $titled ? 'Dr. '.$staff->name : $staff->name;
    }

    public static function displayById(int $staffId): ?string
    {
        $staff = BranchDB::table('staff')->where('id', $staffId)->first(['id', 'name', 'user_id', 'branch_id']);

        return $staff ? self::display($staff) : null;
    }
}
