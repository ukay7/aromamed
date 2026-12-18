<?php

namespace App\Services;

use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * What a person does and when they work. The account lives in users, the profile in staff,
 * their specialties in staff_categories and the exact treatments in service_staff.
 */
class BookingProfileService
{
    private const COLORS = ['#6b2f50', '#b38a5c', '#5d7a6e', '#4f6d8f', '#a65f4a', '#7a6a9b', '#8a8f3c', '#3f7f86'];

    private const DEFAULT_HOURS = ['starts_at' => '10:00', 'ends_at' => '19:00', 'break_start' => '13:30', 'break_end' => '14:00', 'working_days' => '["1","2","3","4","5","6"]'];

    /** The profile that belongs to an account, including one that was added by name before the account existed. */
    public function staffFor(int $branchId, object $user): ?object
    {
        $staff = DB::table('staff')->where('branch_id', $branchId);

        return (clone $staff)->where('user_id', $user->id)->first()
            ?? (clone $staff)->whereNull('user_id')->where('name', $user->name)->first();
    }

    /** @return array<string, mixed> */
    public function form(int $branchId, object $user, ?object $staff): array
    {
        $hours = $staff ?? DB::table('staff')->where('branch_id', $branchId)->where('status', 'active')->latest('id')->first() ?? (object) self::DEFAULT_HOURS;
        $specialties = $staff ? DB::table('staff_categories')->where('staff_id', $staff->id)->pluck('service_category_id')->all() : [];
        $assigned = $staff ? DB::table('service_staff')->where('staff_id', $staff->id)->pluck('service_id')->all() : [];
        $services = DB::table('services')->where('branch_id', $branchId)->where(fn ($query) => $query->where('status', 'active')->orWhereIn('id', $assigned))->orderBy('id')->get(['id', 'name', 'category_id'])->groupBy('category_id');
        $time = fn (?string $value): string => $value ? substr($value, 0, 5) : '';

        return [
            'name' => $user->name,
            'starts_at' => $time($hours->starts_at), 'ends_at' => $time($hours->ends_at),
            'break_start' => $time($hours->break_start), 'break_end' => $time($hours->break_end),
            'working_days' => array_map('intval', json_decode($hours->working_days, true)),
            'color' => $staff->color ?? self::COLORS[DB::table('staff')->where('branch_id', $branchId)->count() % count(self::COLORS)],
            'categories' => DB::table('service_categories')->where('branch_id', $branchId)->orderBy('id')->get(['id', 'name', 'color'])->map(fn (object $category): array => [
                'id' => $category->id, 'name' => $category->name, 'color' => $category->color, 'selected' => in_array($category->id, $specialties, true),
                'services' => $services->get($category->id, collect())->map(fn (object $service): array => ['id' => $service->id, 'name' => $service->name, 'selected' => in_array($service->id, $assigned, true)])->all(),
            ])->all(),
        ];
    }

    /** @param array<string, mixed> $data */
    public function save(int $branchId, array $data, object $user, ?object $staff): int
    {
        $this->assertBreak($data);
        $categories = array_map('intval', $data['category_ids']);
        $services = array_map('intval', $data['service_ids']);
        if (DB::table('services')->where('branch_id', $branchId)->whereIn('id', $services)->whereNotIn('category_id', $categories)->exists()) {
            throw ValidationException::withMessages(['service_ids' => 'Choose treatments from the selected specialties only.']);
        }

        return DB::transaction(function () use ($branchId, $data, $user, $staff, $categories, $services): int {
            $values = [
                'starts_at' => $data['starts_at'], 'ends_at' => $data['ends_at'], 'break_start' => $data['break_start'] ?? null, 'break_end' => $data['break_end'] ?? null,
                'working_days' => json_encode(array_map('strval', $data['working_days'])), 'color' => $data['color'], 'specialty' => '', 'user_id' => $user->id, 'name' => $user->name, 'email' => $user->email, 'updated_at' => now(),
            ];
            if ($staff) {
                DB::table('staff')->where('id', $staff->id)->update($values);
                $staffId = $staff->id;
            } else {
                $staffId = DB::table('staff')->insertGetId($values + ['branch_id' => $branchId, 'created_at' => now()]);
            }
            DB::table('staff_categories')->where('staff_id', $staffId)->delete();
            DB::table('service_staff')->where('staff_id', $staffId)->delete();
            DB::table('staff_categories')->insert(array_map(fn (int $id): array => ['branch_id' => $branchId, 'staff_id' => $staffId, 'service_category_id' => $id], $categories));
            DB::table('service_staff')->insert(array_map(fn (int $id): array => ['branch_id' => $branchId, 'staff_id' => $staffId, 'service_id' => $id], $services));
            $this->refreshSpecialties([$staffId]);
            $this->syncAccount($branchId, $user->id);

            return $staffId;
        });
    }

    /** Keeps the profile in step after an account or its user type changes: one name, one email, one active switch. */
    public function syncAccount(int $branchId, int $userId): void
    {
        $user = DB::table('users')->find($userId);
        $membership = DB::table('branch_user')->join('roles', 'roles.id', '=', 'branch_user.role_id')->where('branch_user.branch_id', $branchId)->where('branch_user.user_id', $userId)->first(['branch_user.active', 'branch_user.bookable', 'roles.active as role_active']);
        DB::table('staff')->where('user_id', $userId)->update(['name' => $user->name, 'email' => $user->email, 'updated_at' => now()]);
        DB::table('staff')->where('branch_id', $branchId)->where('user_id', $userId)
            ->update(['status' => $membership?->active && $membership->bookable && $membership->role_active ? 'active' : 'inactive']);
    }

    /**
     * A person given a treatment also gets its category as a specialty.
     *
     * @param  list<int>  $staffIds
     */
    public function addSpecialty(int $branchId, int $categoryId, array $staffIds): void
    {
        DB::table('staff_categories')->insertOrIgnore(array_map(fn (int|string $id): array => ['branch_id' => $branchId, 'staff_id' => (int) $id, 'service_category_id' => $categoryId], $staffIds));
        $this->refreshSpecialties($staffIds);
    }

    /**
     * Writes the category names into staff.specialty, which is what clients and the calendar read.
     *
     * @param  list<int>  $staffIds
     */
    public function refreshSpecialties(array $staffIds): void
    {
        foreach ($staffIds as $staffId) {
            $names = DB::table('staff_categories')->join('service_categories', 'service_categories.id', '=', 'staff_categories.service_category_id')
                ->where('staff_id', $staffId)->orderBy('service_categories.id')->pluck('service_categories.name');
            DB::table('staff')->where('id', $staffId)->update(['specialty' => Str::limit($names->implode(', '), 250)]);
        }
    }

    /** @param array<string, mixed> $data */
    private function assertBreak(array $data): void
    {
        if (! empty($data['break_start']) !== ! empty($data['break_end'])) {
            throw ValidationException::withMessages(['break_start' => 'Set both break start and end times.']);
        }
        if (! empty($data['break_start']) && ($data['break_start'] < $data['starts_at'] || $data['break_end'] > $data['ends_at'])) {
            throw ValidationException::withMessages(['break_start' => 'Breaks must be inside working hours.']);
        }
    }
}
