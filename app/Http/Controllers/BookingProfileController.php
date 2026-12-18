<?php

namespace App\Http\Controllers;

use App\Services\{BookingProfileService, BranchContext, BranchDB, BranchValidation, ClinicAccess};
use Illuminate\Http\{JsonResponse, Request};
use Illuminate\Support\Facades\DB;

class BookingProfileController extends Controller
{
    public function __construct(private BookingProfileService $profiles, private ClinicAccess $access) {}

    public function show(Request $request, int $id): JsonResponse
    {
        [$branch, $user, $staff] = $this->person($request, $id, 'view');

        return response()->json($this->profiles->form($branch, $user, $staff));
    }

    public function save(Request $request, int $id): JsonResponse
    {
        [$branch, $user, $staff] = $this->person($request, $id, 'edit');
        $data = $request->validate([
            'category_ids' => 'required|array|min:1', 'category_ids.*' => ['integer', 'distinct', BranchValidation::exists('service_categories')],
            'service_ids' => 'present|array', 'service_ids.*' => ['integer', 'distinct', BranchValidation::exists('services')],
            'working_days' => 'required|array|min:1', 'working_days.*' => 'integer|between:0,6|distinct',
            'starts_at' => 'required|date_format:H:i', 'ends_at' => 'required|date_format:H:i|after:starts_at',
            'break_start' => 'nullable|date_format:H:i', 'break_end' => 'nullable|date_format:H:i|after:break_start',
            'color' => 'required|regex:/^#[a-fA-F0-9]{6}$/',
        ], [
            'category_ids.required' => 'Choose at least one specialty.', 'working_days.required' => 'Choose at least one working day.',
            'ends_at.after' => 'Work must end after it starts.', 'break_end.after' => 'The break must end after it starts.',
        ]);
        $staffId = $this->profiles->save($branch, $data, $user, $staff);
        $this->access->audit($request->user(), $staff ? 'updated' : 'created', 'staff', $staffId);
        $status = BranchDB::table('staff')->where('id', $staffId)->value('status');

        return response()->json(['id' => $staffId, 'message' => match (true) {
            $status !== 'active' => "Saved. {$user->name} cannot be booked right now.",
            ! $data['service_ids'] => "Saved. Add a treatment to this specialty before clients can book {$user->name}.",
            default => "{$user->name} can now be booked.",
        }]);
    }

    /** @return array{0:int, 1:object, 2:?object} */
    private function person(Request $request, int $id, string $action): array
    {
        $this->access->authorize($request->user(), 'users', $action);
        $branch = app(BranchContext::class)->requireBranch();
        $user = BranchDB::table('users')->find($id);
        abort_unless($user, 404);
        $bookable = DB::table('branch_user')->where('branch_id', $branch)->where('user_id', $id)->value('bookable');
        abort_unless($bookable, 422, 'Tick “Clients can book this person” on the user first.');

        return [$branch, $user, $this->profiles->staffFor($branch, $user)];
    }
}
