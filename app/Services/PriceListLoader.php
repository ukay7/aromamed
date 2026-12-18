<?php

namespace App\Services;

use Illuminate\Support\Facades\{DB, Hash};
use Illuminate\Support\Str;

/**
 * Loads the Aroma price list (config/price_list.php) into one branch.
 * Safe to run again: categories, services and packages are matched by name and updated in place.
 */
class PriceListLoader
{
    public function __construct(private BookingProfileService $profiles) {}

    /**
     * What load() would add to a branch, without changing anything.
     *
     * @return array<string, mixed>
     */
    public function preview(int $branchId): array
    {
        $branch = DB::table('branches')->find($branchId);
        abort_unless($branch, 404, 'Branch not found.');
        $list = config('price_list');
        $categories = [];
        $packages = [];
        foreach ($list['categories'] as $categoryName => $category) {
            $services = [];
            foreach ($category['services'] as [$name, $duration, $price, $sessions, $packagePrice]) {
                $services[] = ['name' => $name, 'duration' => $duration, 'price_cents' => $price * 100];
                if ($sessions) {
                    $packages[] = ['category' => $categoryName, 'name' => $name, 'sessions' => $sessions, 'price_cents' => $packagePrice * 100, 'saving_cents' => max(0, $price * $sessions - $packagePrice) * 100];
                }
            }
            $categories[] = ['name' => $categoryName, 'color' => $category['color'], 'buffer' => $category['buffer'], 'services' => $services];
        }
        $names = array_merge(...array_map(fn (array $category): array => array_column($category['services'], 'name'), $categories));
        $existing = DB::table('services')->where('branch_id', $branchId)->where('status', 'active')->orderBy('name')->pluck('name');

        return [
            'branch' => $branch->name,
            'currency' => $branch->currency,
            'categories' => $categories,
            'packages' => $packages,
            'team' => array_map(fn (array $member): array => [
                'name' => $member['name'], 'role' => $member['role'], 'email' => $this->loginEmail($member, $branch), 'categories' => $member['categories'] ?? [],
                'exists' => DB::table('users')->where('email', $this->loginEmail($member, $branch))->exists(),
            ], $list['team']),
            'has_staff' => DB::table('staff')->where('branch_id', $branchId)->where('status', 'active')->exists(),
            'already_loaded' => $existing->intersect($names)->isNotEmpty(),
            'others' => $existing->diff($names)->values()->all(),
        ];
    }

    /** @param array<string, mixed> $member */
    private function loginEmail(array $member, object $branch): string
    {
        return $member['login'].'.'.$branch->slug.'@aroma.test';
    }

    /**
     * @return array{categories:int, services:int, packages:int, hidden:int, practitioners:list<string>, accounts:list<array{name:string, email:string, role:string, password:?string}>}
     */
    public function load(int $branchId, bool $withTeam = false, bool $hideOthers = false): array
    {
        return DB::transaction(function () use ($branchId, $withTeam, $hideOthers): array {
            $branch = DB::table('branches')->lockForUpdate()->find($branchId);
            abort_unless($branch, 404, 'Branch not found.');
            $list = config('price_list');
            $summary = ['categories' => 0, 'services' => 0, 'packages' => 0, 'hidden' => 0, 'practitioners' => [], 'accounts' => []];
            $serviceIdsByCategory = [];
            $categoryIds = [];

            foreach ($list['categories'] as $categoryName => $category) {
                $categoryId = $this->upsert('service_categories', $branchId, ['name' => $categoryName], ['color' => $category['color']]);
                $categoryIds[$categoryName] = $categoryId;
                $summary['categories']++;
                foreach ($category['services'] as [$name, $duration, $price, $sessions, $packagePrice, $description]) {
                    $serviceId = $this->upsert('services', $branchId, ['name' => $name], [
                        'category_id' => $categoryId, 'description' => $description, 'duration' => $duration, 'buffer' => $category['buffer'],
                        'price_cents' => $price * 100, 'online_booking' => true, 'status' => 'active',
                    ], ['requires_consent' => false]);
                    $serviceIdsByCategory[$categoryName][] = $serviceId;
                    $summary['services']++;
                    if ($sessions) {
                        $this->upsert('packages', $branchId, ['name' => $name.' – '.$sessions.' sessions'], [
                            'service_id' => $serviceId, 'sessions' => $sessions, 'valid_days' => $category['package_valid_days'],
                            'price_cents' => $packagePrice * 100, 'status' => 'active',
                        ]);
                        $summary['packages']++;
                    }
                }
            }

            if ($hideOthers) {
                $loaded = array_merge(...array_values($serviceIdsByCategory));
                $others = DB::table('services')->where('branch_id', $branchId)->whereNotIn('id', $loaded)->where('status', 'active')->pluck('id');
                DB::table('services')->whereIn('id', $others)->update(['status' => 'inactive', 'online_booking' => false, 'updated_at' => now()]);
                DB::table('packages')->where('branch_id', $branchId)->whereIn('service_id', $others)->update(['status' => 'inactive', 'updated_at' => now()]);
                $summary['hidden'] = $others->count();
            }

            $team = $withTeam ? $this->createTeam($branch, $list['team'], $summary) : [];
            if (! $team) {
                $existing = DB::table('staff')->where('branch_id', $branchId)->where('status', 'active')->pluck('id')->all();
                if (! $existing) {
                    $team = $this->createTeam($branch, array_values(array_filter($list['team'], fn ($member) => isset($member['categories']))), $summary, false);
                } else {
                    $team = [['staff_id' => null, 'categories' => array_keys($serviceIdsByCategory), 'all' => $existing]];
                }
            }

            foreach ($team as $member) {
                $staffIds = $member['all'] ?? [$member['staff_id']];
                foreach ($member['categories'] as $categoryName) {
                    $this->profiles->addSpecialty($branchId, $categoryIds[$categoryName], $staffIds);
                    foreach ($serviceIdsByCategory[$categoryName] ?? [] as $serviceId) {
                        foreach ($staffIds as $staffId) {
                            DB::table('service_staff')->insertOrIgnore(['branch_id' => $branchId, 'service_id' => $serviceId, 'staff_id' => $staffId]);
                        }
                    }
                }
            }

            return $summary;
        });
    }

    /**
     * @param  list<array<string, mixed>>  $members
     * @return list<array{staff_id:int, categories:list<string>}>
     */
    private function createTeam(object $branch, array $members, array &$summary, bool $withLogins = true): array
    {
        $roles = DB::table('roles')->where('branch_id', $branch->id)->pluck('id', 'name');
        $practitioners = [];
        foreach ($members as $member) {
            $userId = null;
            if ($withLogins) {
                $email = $this->loginEmail($member, $branch);
                $roleId = $roles[$member['role']] ?? null;
                abort_unless($roleId, 422, "{$branch->name} has no user type called {$member['role']}. Add it under Roles & permissions, then load again.");
                $user = DB::table('users')->where('email', $email)->first();
                $password = null;
                if (! $user) {
                    $password = Str::password(14, symbols: false);
                    $userId = DB::table('users')->insertGetId([
                        'name' => $member['name'], 'email' => $email, 'password' => Hash::make($password), 'organization_id' => $branch->organization_id,
                        'is_org_owner' => false, 'role_id' => $roleId, 'active' => true, 'email_verified_at' => now(), 'created_at' => now(), 'updated_at' => now(),
                    ]);
                } else {
                    $userId = $user->id;
                }
                DB::table('branch_user')->updateOrInsert(['branch_id' => $branch->id, 'user_id' => $userId], ['role_id' => $roleId, 'active' => true, 'bookable' => ! empty($member['categories']), 'created_at' => now(), 'updated_at' => now()]);
                $summary['accounts'][] = ['name' => $member['name'], 'email' => $email, 'role' => $member['role'], 'password' => $password];
            }
            if (empty($member['categories'])) {
                continue;
            }
            $staffId = $this->upsert('staff', $branch->id, ['name' => $member['name']], [
                'specialty' => implode(', ', $member['categories']), 'user_id' => $userId, 'color' => $member['color'], 'status' => 'active',
            ], ['starts_at' => '10:00', 'ends_at' => '19:00', 'break_start' => '13:30', 'break_end' => '14:00', 'working_days' => json_encode(['1', '2', '3', '4', '5', '6'])]);
            $summary['practitioners'][] = $member['name'];
            $practitioners[] = ['staff_id' => $staffId, 'categories' => $member['categories']];
        }

        return $practitioners;
    }

    /**
     * Insert or update a branch row matched by $match. $insertOnly values are written only when the row is new.
     *
     * @param  array<string, mixed>  $match
     * @param  array<string, mixed>  $values
     * @param  array<string, mixed>  $insertOnly
     */
    private function upsert(string $table, int $branchId, array $match, array $values, array $insertOnly = []): int
    {
        $existing = DB::table($table)->where('branch_id', $branchId)->where($match)->value('id');
        if ($existing) {
            DB::table($table)->where('id', $existing)->update($values + ['updated_at' => now()]);

            return $existing;
        }

        return DB::table($table)->insertGetId($match + $values + $insertOnly + ['branch_id' => $branchId, 'created_at' => now(), 'updated_at' => now()]);
    }
}
