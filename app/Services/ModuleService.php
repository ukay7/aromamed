<?php

namespace App\Services;

use App\Models\User;
use Carbon\CarbonImmutable;
use App\Services\BranchDB as DB;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class ModuleService
{
    public function save(string $module, array $data, User $user, ?int $id = null): int
    {
        $definition = app(ClinicAccess::class)->definition($module);
        abort_if(($definition['readonly'] ?? false) || (($definition['immutable'] ?? false) && $id), 403, 'This record is immutable.');
        if ($module === 'users') { return app(BranchUserService::class)->save($data,$user,$id); }
        return DB::transaction(function () use ($module, $data, $user, $id, $definition): int {
            $existing = $id ? DB::table($module)->lockForUpdate()->find($id) : null;
            if ($id && ! $existing) { abort(404); }
            foreach ($definition['fields'] as $key => $field) {
                if ($field['type'] === 'money' && isset($data[$key])) { $data[$key] = (int) round($data[$key] * 100); }
                if ($field['type'] === 'checkbox') { $data[$key] = (bool) ($data[$key] ?? false); }
                if ($field['type'] === 'datetime-local' && ! empty($data[$key])) { $data[$key] = CarbonImmutable::parse($data[$key])->format('Y-m-d H:i:s'); }
                if ($field['type'] === 'image') { $data = $this->image($module, $key, $data, $existing); }
            }
            unset($data['remove_image']);
            if ($module === 'appointments') { return app(AppointmentService::class)->save($data, $id); }
            if ($module === 'stock_movements') { return app(BillingService::class)->stock($data, $user); }
            if ($module === 'menu_items') {
                $validModules = [...array_keys(config('clinic.modules')), 'dashboard', 'reports', 'settings'];
                if (! empty($data['module']) && ! in_array($data['module'], $validModules, true)) { throw ValidationException::withMessages(['module' => 'Choose an existing module key.']); }
                $parent = $data['parent_id'] ?? null; $seen = [];
                while ($parent) {
                    if ((int) $parent === $id || in_array($parent, $seen, true)) { throw ValidationException::withMessages(['parent_id' => 'A sidebar item cannot contain itself or create a cycle.']); }
                    $seen[] = $parent; $parent = DB::table('menu_items')->where('id', $parent)->value('parent_id');
                }
            }
            if ($module === 'menu_items') { $data['icon'] = $data['icon'] ?: 'circle'; }
            if ($module === 'leads' && $existing && $existing->client_id) { $data['status'] = 'converted'; }
            if ($module === 'services') {
                if (! empty($data['booking_consent_template_id']) && ! DB::table('form_templates')->where('id', $data['booking_consent_template_id'])->where('status', 'active')->exists()) {
                    throw ValidationException::withMessages(['booking_consent_template_id' => 'Choose an active consent form for online booking.']);
                }
                foreach (['required_room_id' => ['room', 'chair'], 'required_device_id' => ['device']] as $field => $types) {
                    if (! empty($data[$field]) && ! DB::table('resources')->where('id', $data[$field])->where('status', 'active')->whereIn('type', $types)->exists()) { throw ValidationException::withMessages([$field => 'Choose an active resource of the correct type.']); }
                }
                $hours = array_key_exists('hours', $data) ? $this->serviceHours($data['hours']) : null;
                unset($data['hours']);
                if (array_key_exists('slot_minutes', $data)) { $data['slot_minutes'] = $data['slot_minutes'] ?: null; }
                if (array_key_exists('capacity', $data) || ! $existing) { $data['capacity'] = max(1, (int) ($data['capacity'] ?? 1)); }
            }
            if ($module === 'blocked_times') {
                DB::table('staff')->where('id', $data['staff_id'])->lockForUpdate()->first();
                if (DB::table('appointments')->where('staff_id', $data['staff_id'])->whereNotIn('status', ['cancelled', 'no_show'])->where('starts_at', '<', $data['ends_at'])->where('occupied_until', '>', $data['starts_at'])->exists()) { throw ValidationException::withMessages(['starts_at' => 'Move existing appointments before blocking this time.']); }
            }
            if ($module === 'client_packages') {
                $package = DB::table('packages')->find($data['package_id']);
                if ($package->status !== 'active') { throw ValidationException::withMessages(['package_id' => 'Choose an active package.']); }
                $data['sessions_total'] = $package->sessions;
                $data['expires_on'] = CarbonImmutable::parse($data['starts_on'])->addDays($package->valid_days)->toDateString();
            }
            if ($module === 'memberships') {
                $plan = DB::table('membership_plans')->find($data['membership_plan_id']);
                $data['expires_on'] = CarbonImmutable::parse($data['starts_on'])->addDays($plan->valid_days)->toDateString();
            }
            if ($module === 'follow_ups' && ! empty($data['appointment_id']) && ! DB::table('appointments')->where('id', $data['appointment_id'])->where('client_id', $data['client_id'])->exists()) {
                throw ValidationException::withMessages(['appointment_id' => 'The visit must belong to the selected client.']);
            }
            if ($module === 'follow_ups' && ! $existing) { $data['created_by'] = $user->id; }
            if ($module === 'form_templates') { $data['kind'] = ($data['kind'] ?? null) ?: ($existing->kind ?? 'consent'); }
            $stockChange = $module === 'products' && isset($data['stock']) ? (int) $data['stock'] - (int) ($existing->stock ?? 0) : 0;
            if ($module === 'products') { unset($data['stock']); }
            if ($module === 'treatment_records') {
                if ($existing && $existing->status === 'finalized') { throw ValidationException::withMessages(['status' => 'Finalized records cannot be edited. Add an amendment instead.']); }
                $data['author_id'] = $existing->author_id ?? $user->id;
                $appointment = DB::table('appointments')->find($data['appointment_id']);
                if (in_array($appointment->status, ['cancelled', 'no_show'], true)) { throw ValidationException::withMessages(['appointment_id' => 'Cannot document a cancelled or missed appointment.']); }
            }
            if ($module === 'record_amendments') {
                if (DB::table('treatment_records')->where('id', $data['treatment_record_id'])->value('status') !== 'finalized') { throw ValidationException::withMessages(['treatment_record_id' => 'Finalize the treatment record before adding an amendment.']); }
                $data['author_id'] = $user->id;
            }
            if ($module === 'form_templates' && $existing && $existing->content !== $data['content']) { $data['version'] = $existing->version + 1; }
            if (in_array($module, ['photos', 'consents'], true) && ! empty($data['appointment_id'])) {
                if (! DB::table('appointments')->where('id', $data['appointment_id'])->where('client_id', $data['client_id'])->exists()) { throw ValidationException::withMessages(['appointment_id' => 'The appointment must belong to the selected client.']); }
            }
            if ($module === 'consents') {
                $template = DB::table('form_templates')->find($data['form_template_id']);
                if ($template->status !== 'active') { throw ValidationException::withMessages(['form_template_id' => 'Choose an active consent form.']); }
                unset($data['acknowledged']); $data['responses'] ??= ''; $data['template_snapshot'] = $template->content; $data['version'] = $template->version; $data['signed_at'] = now(); $data['recorded_by'] = $user->id;
            }
            if ($module === 'photos') {
                $data['mime'] = $data['file']->getMimeType(); $data['path'] = $data['file']->store('branches/'.app(BranchContext::class)->requireBranch().'/client-files', 'local'); unset($data['file']);
            }
            if ($module === 'reward_entries') {
                DB::table('clients')->where('id', $data['client_id'])->lockForUpdate()->first();
                if ($previous = DB::table('reward_entries')->where('request_id', $data['request_id'])->first()) { return $previous->id; }
                if (DB::table('reward_entries')->where('client_id', $data['client_id'])->sum('points') + $data['points'] < 0) { throw ValidationException::withMessages(['points' => 'Not enough reward points.']); }
            }
            if ($module === 'campaigns' && $existing && $existing->status !== 'draft') { throw ValidationException::withMessages(['name' => 'Queued campaigns are preserved. Create a new draft.']); }
            $data['updated_at'] = now();
            if ($id) { DB::table($module)->where('id', $id)->update($data); }
            else { $id = DB::table($module)->insertGetId($data + ['created_at' => now()]); }
            if ($module === 'services' && $hours !== null) {
                DB::table('service_hours')->where('service_id', $id)->delete();
                DB::table('service_hours')->insert(array_map(fn (array $row): array => $row + ['service_id' => $id], $hours));
            }
            if ($module === 'services' && $existing && (int) $existing->category_id !== (int) $data['category_id']) {
                app(BookingProfileService::class)->addSpecialty(app(BranchContext::class)->requireBranch(), (int) $data['category_id'], DB::table('service_staff')->where('service_id', $id)->pluck('staff_id')->all());
            }
            if ($module === 'service_categories' && $existing) { app(BookingProfileService::class)->refreshSpecialties(DB::table('staff_categories')->where('service_category_id', $id)->pluck('staff_id')->all()); }
            if ($module === 'treatment_records' && ! empty($data['follow_up_on'])) {
                app(FollowUps::class)->fromRecord($appointment, $data['follow_up_on'], $user->id);
            }
            if ($stockChange !== 0) {
                app(BillingService::class)->stock(['product_id' => $id, 'quantity' => $stockChange, 'reason' => $existing ? 'Stock count updated' : 'Opening stock', 'request_id' => 'count-'.$id.'-'.Str::uuid()], $user);
            }
            return $id;
        }, 3);
    }

    /**
     * The days and times a treatment runs, from the treatment form. An empty list means it follows the hours
     * of the team who do it. Each day can have up to six time ranges that do not overlap.
     *
     * @return list<array{weekday: int, starts_at: string, ends_at: string}>
     */
    private function serviceHours(?string $json): array
    {
        $rows = json_decode((string) ($json ?: '[]'), true);
        if (! is_array($rows) || count($rows) > 42) {
            throw ValidationException::withMessages(['hours' => 'The days and times could not be read. Please set them again.']);
        }
        $days = ['Sunday', 'Monday', 'Tuesday', 'Wednesday', 'Thursday', 'Friday', 'Saturday'];
        $clean = [];
        foreach ($rows as $row) {
            $day = $row['day'] ?? null;
            $from = (string) ($row['from'] ?? '');
            $to = (string) ($row['to'] ?? '');
            if (! is_int($day) || $day < 0 || $day > 6 || ! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $from) || ! preg_match('/^([01]\d|2[0-3]):[0-5]\d$/', $to)) {
                throw ValidationException::withMessages(['hours' => 'Each time needs a day, a start and an end.']);
            }
            if ($from >= $to) {
                throw ValidationException::withMessages(['hours' => $days[$day].': the end time must be after the start time.']);
            }
            $clean[] = ['weekday' => $day, 'starts_at' => $from, 'ends_at' => $to];
        }
        usort($clean, fn (array $left, array $right): int => [$left['weekday'], $left['starts_at']] <=> [$right['weekday'], $right['starts_at']]);
        foreach ($clean as $index => $row) {
            $previous = $clean[$index - 1] ?? null;
            if ($previous && $previous['weekday'] === $row['weekday'] && $row['starts_at'] < $previous['ends_at']) {
                throw ValidationException::withMessages(['hours' => $days[$row['weekday']].': two time ranges overlap. Join them into one.']);
            }
        }
        if (collect($clean)->countBy('weekday')->max() > 6) {
            throw ValidationException::withMessages(['hours' => 'Use at most six time ranges on one day.']);
        }

        return $clean;
    }

    /**
     * Keeps a saved picture unless a new one is uploaded or removal is ticked.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function image(string $module, string $key, array $data, ?object $existing): array
    {
        $old = $existing->{$key} ?? null;
        if (($data[$key] ?? null) instanceof UploadedFile) {
            $data[$key] = ClinicBrand::storeImage($data[$key], app(BranchContext::class)->requireBranch(), 'catalog', $module);
        } elseif (! empty($data['remove_image'])) {
            $data[$key] = null;
        } else {
            unset($data[$key]);

            return $data;
        }
        if ($old && $old !== $data[$key]) {
            \Illuminate\Support\Facades\DB::afterCommit(fn () => Storage::disk('local')->delete($old));
        }

        return $data;
    }

    public function labels(string $table): array
    {
        return match ($table) {
            'appointments' => DB::table('appointments')->join('clients', 'clients.id', '=', 'appointments.client_id')->join('services', 'services.id', '=', 'appointments.service_id')->select('appointments.id', 'clients.name', 'services.name as service', 'appointments.starts_at')->get()->mapWithKeys(fn ($r): array => [$r->id => BookingDocuments::reference($r->id).' · '.$r->name.' · '.$r->service.' · '.\Carbon\CarbonImmutable::parse($r->starts_at)->format('M j, Y g:i A')])->all(),
            'client_packages' => DB::table('client_packages')->join('clients', 'clients.id', '=', 'client_packages.client_id')->join('packages', 'packages.id', '=', 'client_packages.package_id')->select('client_packages.*', 'clients.name', 'packages.name as package')->get()->mapWithKeys(fn ($r): array => [$r->id => $r->name.' · '.$r->package.' · '.($r->sessions_total - $r->sessions_used).' left'])->all(),
            'treatment_records' => DB::table('treatment_records')->join('appointments', 'appointments.id', '=', 'treatment_records.appointment_id')->join('clients', 'clients.id', '=', 'appointments.client_id')->join('services', 'services.id', '=', 'appointments.service_id')->get(['treatment_records.id', 'clients.name', 'services.name as service', 'appointments.starts_at'])->mapWithKeys(fn ($r): array => [$r->id => $r->name.' · '.$r->service.' · '.\Carbon\CarbonImmutable::parse($r->starts_at)->format('M j, Y')])->all(),
            'waitlist' => DB::table('waitlist')->join('clients', 'clients.id', '=', 'waitlist.client_id')->select('waitlist.id', 'clients.name', 'waitlist.preferred_date', 'waitlist.status')->get()->mapWithKeys(fn ($r): array => [$r->id => $r->name.' · '.$r->preferred_date.' · '.$r->status])->all(),
            'menu_items' => DB::table('menu_items')->pluck('label', 'id')->all(),
            default => DB::table($table)->pluck('name', 'id')->all(),
        };
    }
}
