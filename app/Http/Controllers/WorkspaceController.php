<?php

namespace App\Http\Controllers;

use App\Models\Role;
use App\Services\BookingAvailability;
use App\Services\BookingProfileService;
use App\Services\ClinicAccess;
use App\Services\ClinicBrand;
use App\Services\SiteCatalog;
use App\Services\SiteContent;
use Illuminate\Support\Facades\Storage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use App\Services\BranchDB as DB;
use App\Services\BranchContext;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class WorkspaceController extends Controller
{
    public function bootstrap(Request $request, ClinicAccess $access): JsonResponse
    {
        $user = $request->user();
        $context = app(BranchContext::class);
        abort_unless($user->active, 403);
        $modules = [];
        foreach (config('clinic.modules') as $key => $definition) {
            if (! $access->hasScreen($key)) { continue; }
            $permission = $definition['permission'] ?? $key;
            if (! $context->aggregate && $user->allowed($permission.'.view')) {
                $modules[$key] = $definition + ['can_create' => ! ($definition['readonly'] ?? false) && $user->allowed($permission.'.create'), 'can_edit' => ! (($definition['readonly'] ?? false) || ($definition['immutable'] ?? false)) && $user->allowed($permission.'.edit'), 'can_delete' => ($definition['deletable'] ?? false) && $user->allowed($permission.'.edit')];
            }
        }
        $organization = \Illuminate\Support\Facades\DB::table('organizations')->find($context->organizationId);
        $branches = $context->accessible($user);
        $branch = $branches->firstWhere('id',$context->branchId);
        $settings = $context->aggregate ? ['clinic_name'=>$organization->name,'location'=>'All branches','currency'=>$organization->currency,'timezone'=>$organization->timezone,'tax_percent'=>0] : DB::table('settings')->whereIn('key',['clinic_name','location','currency','timezone','tax_percent','booking_slot_minutes'])->pluck('value','key')->all();
        if ($context->aggregate && $branches->pluck('currency')->unique()->count() === 1) { $settings['currency']=$branches->first()->currency; }
        return response()->json(['logo_url'=>ClinicBrand::card($context->aggregate ? null : $context->branchId)['logo_url'],'theme'=>app(\App\Services\BranchTheme::class)->current(),'themes'=>config('clinic_themes'),'user'=>['name'=>$user->name,'role'=>$user->is_org_owner ? 'Organization Owner' : $user->branchRole()?->name,'is_org_owner'=>$user->is_org_owner], 'organization'=>$organization,'branches'=>$branches,'branch'=>$branch,'selected_branch'=>$context->aggregate?'all':$context->branchId,'aggregate'=>$context->aggregate,'menu'=>$access->menu($user),'modules'=>$modules,'settings'=>$settings,'booking_url'=>$branch?'/book/'.$branch->slug:'/book','features'=>['add_branches'=>(bool) config('clinic.add_branches')],'permissions'=>['dashboard'=>$user->allowed('dashboard.view'),'reports'=>$user->allowed('reports.view'),'settings'=>!$context->aggregate && $user->allowed('settings.view'),'settings_edit'=>!$context->aggregate && $user->allowed('settings.edit')]]);
    }

    public function login(Request $request): mixed
    {
        $data = $request->validate(['email' => 'required|email', 'password' => 'required|string']);
        $data['email'] = mb_strtolower(trim($data['email']));
        if (! Auth::attempt($data + ['active' => true])) { throw ValidationException::withMessages(['email' => 'The login details are incorrect or the account is inactive.']); }
        if (! Auth::user()->organization_id || app(BranchContext::class)->accessible(Auth::user())->isEmpty()) {
            Auth::logout(); throw ValidationException::withMessages(['email'=>'Your access is switched off right now. Ask the clinic owner to turn it back on.']);
        }
        $request->session()->regenerate();
        $request->session()->forget('branch_id');
        return redirect('/admin');
    }

    public function logout(Request $request): mixed
    {
        Auth::logout(); $request->session()->invalidate(); $request->session()->regenerateToken();
        return redirect('/login');
    }

    public function roles(Request $request, ClinicAccess $access): JsonResponse
    {
        abort_unless($request->user()->allowed('access.view'), 403);
        $branch = app(BranchContext::class)->requireBranch();
        $members = DB::table('branch_user')->join('users', 'users.id', '=', 'branch_user.user_id')->orderBy('users.name')->get(['branch_user.role_id', 'users.name'])->groupBy('role_id');
        $own = $request->user()->branchRole()?->id;
        $order = array_flip(['Manager', 'Doctor', 'Practitioner', 'Receptionist', 'Accountant']);
        $roles = Role::where('branch_id',$branch)->with('permissions')->get()
            ->sortBy(fn (Role $role): array => [! $role->is_owner, $order[$role->name] ?? count($order), $role->id])->values()
            ->each(function (Role $role) use ($members, $own): void {
                $role->setAttribute('members', $members->get($role->id, collect())->pluck('name')->all());
                $role->setAttribute('is_own', $role->id === $own);
            });
        return response()->json(['roles' => $roles, 'permissions' => DB::table('permissions')->whereNotIn('module', $access->unusedPermissions())->orderBy('module')->orderBy('id')->get()]);
    }

    public function saveRole(Request $request, ClinicAccess $access, ?int $id = null): JsonResponse
    {
        abort_unless($request->user()->allowed('access.'.($id ? 'edit' : 'create')), 403);
        $branch = app(BranchContext::class)->requireBranch();
        $data = $request->validate(['name' => ['required', 'string', 'max:100', Rule::unique('roles')->where('branch_id',$branch)->ignore($id)], 'description' => 'nullable|string|max:1000', 'permissions' => 'present|array', 'permissions.*' => 'integer|exists:permissions,id|distinct']);
        $role = DB::transaction(function () use ($id, $data, $request, $access): Role {
            $role = $id ? Role::where('branch_id',app(BranchContext::class)->requireBranch())->lockForUpdate()->findOrFail($id) : new Role;
            if ($role->is_owner || ($role->id && $role->id === $request->user()->branchRole()?->id)) { throw ValidationException::withMessages(['name' => 'The administrator role and your own assigned role are protected from permission changes.']); }
            if (! $request->user()->is_org_owner && ! $request->user()->branchRole()?->is_owner) {
                $allowed = $request->user()->branchRole()->permissions()->pluck('permissions.id')->all();
                if (array_diff($data['permissions'], $allowed)) { abort(403, 'You cannot grant permissions you do not have.'); }
            }
            $role->branch_id=app(BranchContext::class)->requireBranch();
            $role->fill(['name' => $data['name'], 'description' => $data['description'] ?? null])->save();
            $selected = DB::table('permissions')->whereIn('id', $data['permissions'])->get();
            $viewIds = DB::table('permissions')->whereIn('module', $selected->pluck('module'))->where('action', 'view')->pluck('id');
            $kept = $role->permissions()->whereIn('module', $access->unusedPermissions())->pluck('permissions.id');
            $role->permissions()->sync(array_unique([...$data['permissions'], ...$viewIds->all(), ...$kept->all()]));
            return $role;
        });
        $access->audit($request->user(), 'permissions_updated', 'roles', $role->id);
        return response()->json(['id' => $role->id, 'message' => 'Role and permissions saved.']);
    }

    /** Switching a user type off blocks everyone who has it, without touching their accounts. */
    public function setRoleStatus(Request $request, ClinicAccess $access, int $id): JsonResponse
    {
        $data = $request->validate(['active' => 'required|boolean']);
        $role = DB::transaction(function () use ($request, $data, $id): Role {
            $role = $this->changeableRole($request, $id);
            $role->active = (bool) $data['active'];
            $role->save();
            foreach (DB::table('branch_user')->where('role_id', $role->id)->pluck('user_id') as $userId) {
                app(BookingProfileService::class)->syncAccount($role->branch_id, $userId);
            }
            return $role;
        });
        $access->audit($request->user(), $role->active ? 'activated' : 'deactivated', 'roles', $role->id);
        return response()->json(['message' => $role->name.($role->active ? ' is on. Its users can sign in again.' : ' is off. Its users cannot sign in.')]);
    }

    public function deleteRole(Request $request, ClinicAccess $access, int $id): JsonResponse
    {
        $name = DB::transaction(function () use ($request, $id): string {
            $role = $this->changeableRole($request, $id);
            if ($count = DB::table('branch_user')->where('role_id', $role->id)->count()) {
                throw ValidationException::withMessages(['role' => "{$count} ".($count === 1 ? 'user has' : 'users have')." the type {$role->name}. Give them another type under Users, then delete it."]);
            }
            \Illuminate\Support\Facades\DB::table('users')->where('role_id', $role->id)->update(['role_id' => null]);
            $role->delete();
            return $role->name;
        });
        $access->audit($request->user(), 'deleted', 'roles', $id);
        return response()->json(['message' => "{$name} deleted."]);
    }

    private function changeableRole(Request $request, int $id): Role
    {
        abort_unless($request->user()->allowed('access.edit'), 403);
        $role = Role::where('branch_id', app(BranchContext::class)->requireBranch())->lockForUpdate()->findOrFail($id);
        if ($role->is_owner || $role->id === $request->user()->branchRole()?->id) {
            throw ValidationException::withMessages(['role' => 'The owner type and your own user type are protected.']);
        }
        return $role;
    }

    public function settings(Request $request): JsonResponse
    {
        abort_unless($request->user()->allowed('settings.view'), 403);
        $branch = app(BranchContext::class)->requireBranch();
        $settings = DB::table('settings')->whereNotIn('key', array_values(ClinicBrand::IMAGES))->pluck('value', 'key')->all();
        $brand = ClinicBrand::details();
        $teamHours = collect(app(SiteCatalog::class)->teamHours($branch))->map(fn (array $row): string => $row['days'].': '.$row['hours'])->implode("\n");

        $unsaved = collect(ClinicBrand::KEYS)->diff(array_values(ClinicBrand::IMAGES))->mapWithKeys(fn (string $key): array => [$key => $brand[$key]])->all();

        return response()->json(SiteContent::aboutTexts($branch) + $settings + $unsaved + [
            'cancellation_notice_hours' => '12', 'booking_slot_minutes' => '15', 'team_hours' => $teamHours,
            'logo_url' => ClinicBrand::imageUrl($brand['logo_path']), 'has_logo' => (bool) $brand['logo_path'],
            'invoice_logo_url' => ClinicBrand::imageUrl($brand['invoice_logo_path']), 'has_invoice_logo' => (bool) $brand['invoice_logo_path'],
            'defaults' => collect(config('clinic_brand'))->except(array_values(ClinicBrand::IMAGES))->filter()->all(),
        ]);
    }

    /** Uploads or removes the website logo or the invoice logo. */
    public function brandImage(Request $request, ClinicAccess $access, string $kind): JsonResponse
    {
        abort_unless($request->user()->allowed('settings.edit'), 403);
        $branch = app(BranchContext::class)->requireBranch();
        $key = ClinicBrand::IMAGES[$kind] ?? abort(404);
        $old = DB::table('settings')->where('key', $key)->value('value');
        if ($request->isMethod('delete')) {
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => null]);
            $message = $kind === 'logo' ? 'Logo removed. The Aroma logo is shown again.' : 'Invoice logo removed. Invoices use the website logo.';
        } else {
            $request->validate(['image' => 'required|image|mimes:png,jpg,jpeg,webp|max:4096|dimensions:min_width=64,min_height=64'], ['image.dimensions' => 'Use an image at least 64 pixels wide and tall.']);
            DB::table('settings')->updateOrInsert(['key' => $key], ['value' => ClinicBrand::storeImage($request->file('image'), $branch, 'brand', $kind)]);
            $message = $kind === 'logo' ? 'Logo saved. It now shows across the website and workspace.' : 'Invoice logo saved.';
        }
        if ($old && $old !== DB::table('settings')->where('key', $key)->value('value')) { Storage::disk('local')->delete($old); }
        $access->audit($request->user(), 'updated', 'settings', null);
        $path = DB::table('settings')->where('key', $key)->value('value');

        return response()->json(['message' => $message, 'url' => ClinicBrand::imageUrl($path ?: ($kind === 'invoice_logo' ? ClinicBrand::details()['logo_path'] : null))]);
    }

    public function saveSettings(Request $request, ClinicAccess $access): JsonResponse
    {
        abort_unless($request->user()->allowed('settings.edit'), 403);
        $branch=app(BranchContext::class)->requireBranch();
        $data = $request->validate([
            'clinic_name' => 'required|string|max:100', 'location' => 'required|string|max:150', 'currency' => 'required|in:CAD,USD,GBP,PKR,AED,EUR', 'timezone' => 'required|timezone', 'tax_percent' => 'required|numeric|between:0,100', 'email' => 'nullable|email', 'phone' => 'nullable|string|max:40', 'booking_notice_hours' => 'required|integer|between:0,168', 'cancellation_notice_hours' => 'sometimes|required|integer|between:0,168', 'booking_slot_minutes' => ['sometimes', 'required', Rule::in(BookingAvailability::STEP_CHOICES)], 'reminder_hours' => 'required|integer|between:1,168',
            'legal_name' => 'nullable|string|max:150', 'tagline' => 'nullable|string|max:120', 'tax_number' => 'nullable|string|max:40', 'address_line' => 'nullable|string|max:150', 'city_line' => 'nullable|string|max:150', 'website' => 'nullable|string|max:255',
            'instagram' => 'nullable|string|max:255', 'facebook' => 'nullable|string|max:255', 'tiktok' => 'nullable|string|max:255', 'youtube' => 'nullable|string|max:255', 'whatsapp' => 'nullable|string|max:255', 'google_reviews' => 'nullable|string|max:255',
            'map_link' => ['nullable', 'string', 'max:500', 'regex:#^https?://#i'], 'opening_hours' => 'nullable|string|max:600',
            'about_intro' => 'nullable|string|max:200', 'about_title' => 'nullable|string|max:120', 'about_text' => 'nullable|string|max:3000', 'about_points' => 'nullable|string|max:400',
            'about_promises_title' => 'nullable|string|max:120', 'about_promises' => 'nullable|string|max:1500', 'about_team_title' => 'nullable|string|max:120', 'about_team_text' => 'nullable|string|max:1000', 'about_team_points' => 'nullable|string|max:800',
            'form_footer' => 'nullable|string|max:2000', 'invoice_footer' => 'nullable|string|max:2000','theme_key'=>['sometimes','required',Rule::in([...array_keys(config('clinic_themes')),'custom'])],'theme_primary'=>'required_if:theme_key,custom|nullable|regex:/^#[a-fA-F0-9]{6}$/','theme_sidebar'=>'required_if:theme_key,custom|nullable|regex:/^#[a-fA-F0-9]{6}$/','theme_background'=>'required_if:theme_key,custom|nullable|regex:/^#[a-fA-F0-9]{6}$/'], ['map_link.regex' => 'Paste the full Google Maps link, starting with https://.']);
        app(\App\Services\BranchTheme::class)->validateColors($data);
        DB::transaction(function () use ($data,$branch): void {
            $existing=\Illuminate\Support\Facades\DB::table('branches')->where('id',$branch)->lockForUpdate()->first();
            if ($data['currency'] !== $existing->currency && DB::table('invoices')->exists()) { throw ValidationException::withMessages(['currency'=>'Currency cannot change after invoices exist.']); }
            foreach ($data as $key => $value) { DB::table('settings')->updateOrInsert(['key'=>$key],['value'=>$value]); }
            \Illuminate\Support\Facades\DB::table('branches')->where('id',$branch)->update(['location'=>$data['location'],'currency'=>$data['currency'],'timezone'=>$data['timezone'],'updated_at'=>now()]);
        });
        $access->audit($request->user(), 'updated', 'settings', null);
        return response()->json(['message' => 'Clinic settings saved.']);
    }
}
