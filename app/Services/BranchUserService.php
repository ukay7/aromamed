<?php

namespace App\Services;

use App\Models\User;
use Illuminate\Support\Facades\{DB, Hash};
use Illuminate\Validation\ValidationException;

class BranchUserService
{
    /** Owners manage everyone. Others manage only people whose user type has no access they lack themselves. */
    public function canManage(User $actor, object $role): bool
    {
        $own = $actor->branchRole();
        if ($actor->is_org_owner || $own?->is_owner) { return true; }
        if (! $own || $role->is_owner) { return false; }
        $assigned = DB::table('permission_role')->where('role_id', $role->id)->pluck('permission_id')->all();

        return ! array_diff($assigned, $own->permissions()->pluck('permissions.id')->all());
    }

    public function save(array $data, User $actor, ?int $id): int
    {
        $context=app(BranchContext::class); $branch=$context->requireBranch();
        return DB::transaction(function () use ($data,$actor,$id,$context,$branch): int {
            $existing=$id?BranchDB::table('users')->lockForUpdate()->find($id):null;
            if ($id && ! $existing) { abort(404); }
            $role=BranchDB::table('roles')->find($data['role_id']); abort_unless($role,422,'Invalid branch role.');
            if (! $role->active && (! $id || (int) DB::table('branch_user')->where('branch_id',$branch)->where('user_id',$id)->value('role_id') !== $role->id)) { throw ValidationException::withMessages(['role_id'=>"The user type {$role->name} is switched off. Turn it on first, or choose another."]); }
            if ($existing?->is_org_owner) { throw ValidationException::withMessages(['role_id'=>'Organization owner accounts cannot be changed through branch user management.']); }
            abort_unless($this->canManage($actor, $role), 403, 'You cannot assign a user type with more access than you have.');
            if ($id) {
                $current = DB::table('roles')->find(DB::table('branch_user')->where('branch_id',$branch)->where('user_id',$id)->value('role_id'));
                abort_unless(! $current || $this->canManage($actor, $current), 403, 'This person has more access than you do. Ask the owner to change this account.');
            }
            if ($id === $actor->id) { throw ValidationException::withMessages(['role_id'=>'Ask another administrator to manage your own branch access.']); }
            if ($existing && ! $actor->is_org_owner && DB::table('branch_user')->where('user_id',$id)->where('branch_id','!=',$branch)->exists()) {
                if ($existing->name !== $data['name'] || $existing->email !== $data['email'] || (array_key_exists('phone',$data) && $existing->phone !== $data['phone']) || ! empty($data['password'])) { throw ValidationException::withMessages(['email'=>'Only the organization owner can change the identity or password of a shared account. Branch access can still be updated.']); }
            }
            $account=['name'=>$data['name'],'email'=>mb_strtolower(trim($data['email'])),'updated_at'=>now()];
            if (array_key_exists('phone',$data)) { $account['phone']=$data['phone']; }
            if (! empty($data['password'])) { $account['password']=Hash::make($data['password']); }
            if ($id) { DB::table('users')->where('id',$id)->where('organization_id',$context->organizationId)->update($account); }
            else { $id=DB::table('users')->insertGetId($account+['organization_id'=>$context->organizationId,'is_org_owner'=>false,'role_id'=>$role->id,'active'=>true,'email_verified_at'=>now(),'created_at'=>now()]); }
            DB::table('branch_user')->updateOrInsert(['branch_id'=>$branch,'user_id'=>$id],['role_id'=>$role->id,'active'=>(bool)($data['active']??false),'created_at'=>now(),'updated_at'=>now()]+(isset($data['bookable'])?['bookable'=>(bool)$data['bookable']]:[]));
            app(BookingProfileService::class)->syncAccount($branch,$id);
            return $id;
        });
    }
}
