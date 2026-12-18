<?php

namespace App\Services;

use App\Services\BranchDB as DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

/**
 * The questions of a clinic form, checked and tidied before saving, and the answers a client gives to them.
 *
 * A form holds sections; each section holds fields: {id, type, label, width, required, options, other, detail, prefill}.
 */
class FormSchema
{
    public const TYPES = [
        'text' => 'Short answer', 'textarea' => 'Long answer', 'email' => 'Email', 'phone' => 'Phone', 'date' => 'Date', 'number' => 'Number',
        'radio' => 'One choice (radio)', 'checkbox' => 'Several choices (checkboxes)', 'select' => 'Dropdown', 'yesno' => 'Yes / No',
        'agree' => 'Tick to agree', 'heading' => 'Small heading', 'note' => 'Text to read',
    ];

    public const CHOICES = ['radio', 'checkbox', 'select'];

    /** What a field can be filled with from the client's record or the visit. */
    public const PREFILL = [
        'name' => 'Client’s name', 'email' => 'Email', 'phone' => 'Phone', 'birth_date' => 'Date of birth', 'address' => 'Address',
        'occupation' => 'Occupation', 'emergency_name' => 'Emergency contact name', 'emergency_phone' => 'Emergency contact number',
        'today' => 'Today’s date', 'service' => 'Treatment of the visit', 'practitioner' => 'Practitioner of the visit',
    ];

    /** Client columns that a form answer may fill in when the client's record has nothing there yet. */
    private const CLIENT_COLUMNS = ['email', 'phone', 'birth_date', 'address', 'occupation', 'emergency_name', 'emergency_phone'];

    /**
     * @param  mixed  $schema  the builder's {sections: [...]}
     * @return array{sections: list<array{id: string, title: string, fields: list<array<string, mixed>>}>}
     */
    public function clean(mixed $schema): array
    {
        $sections = [];
        $ids = [];
        foreach (array_values(is_array($schema['sections'] ?? null) ? $schema['sections'] : []) as $s => $section) {
            $fields = [];
            foreach (array_values(is_array($section['fields'] ?? null) ? $section['fields'] : []) as $f => $field) {
                $type = (string) ($field['type'] ?? '');
                $label = trim((string) ($field['label'] ?? ''));
                $where = 'fields.sections.'.$s.'.fields.'.$f;
                if (! isset(self::TYPES[$type])) {
                    throw ValidationException::withMessages([$where => 'Choose a type for every question.']);
                }
                if ($label === '' || mb_strlen($label) > 2000) {
                    throw ValidationException::withMessages([$where => 'Every question needs a label (up to 2000 characters).']);
                }
                $id = preg_match('/^[a-z0-9_]{2,40}$/', (string) ($field['id'] ?? '')) && ! in_array($field['id'], $ids, true) ? $field['id'] : 'q'.Str::lower(Str::random(8));
                $ids[] = $id;
                $clean = ['id' => $id, 'type' => $type, 'label' => $label, 'width' => in_array($field['width'] ?? '', ['half', 'third'], true) ? $field['width'] : 'full', 'required' => ! in_array($type, ['heading', 'note'], true) && (bool) ($field['required'] ?? false)];
                if (in_array($type, self::CHOICES, true)) {
                    $options = collect($field['options'] ?? [])->map(fn ($option): string => trim((string) $option))->filter()->unique()->take(40)->values()->all();
                    if (count($options) < 1) {
                        throw ValidationException::withMessages([$where => "Add at least one choice to “{$label}”."]);
                    }
                    $clean['options'] = array_map(fn (string $option): string => mb_substr($option, 0, 200), $options);
                    $clean['other'] = $type !== 'select' && (bool) ($field['other'] ?? false);
                }
                if ($type === 'yesno' && trim((string) ($field['detail'] ?? '')) !== '') {
                    $clean['detail'] = mb_substr(trim((string) $field['detail']), 0, 200);
                }
                if (isset(self::PREFILL[$field['prefill'] ?? '']) && in_array($type, ['text', 'textarea', 'email', 'phone', 'date'], true)) {
                    $clean['prefill'] = $field['prefill'];
                }
                $fields[] = $clean;
            }
            $sections[] = ['id' => 's'.($s + 1), 'title' => mb_substr(trim((string) ($section['title'] ?? '')), 0, 150), 'fields' => $fields];
        }
        if (count($sections) > 30 || collect($sections)->sum(fn (array $section): int => count($section['fields'])) > 200) {
            throw ValidationException::withMessages(['fields' => 'A form can have up to 30 sections and 200 questions.']);
        }

        return ['sections' => $sections];
    }

    /**
     * Checks a client's answers against the form and keeps only what the form asks for.
     *
     * @param  array<string, mixed>  $schema
     * @param  array<string, mixed>  $answers
     * @return array<string, string|list<string>>
     */
    public function answers(array $schema, array $answers): array
    {
        $kept = [];
        $errors = [];
        foreach ($schema['sections'] ?? [] as $section) {
            foreach ($section['fields'] ?? [] as $field) {
                if (in_array($field['type'], ['heading', 'note'], true)) {
                    continue;
                }
                $id = $field['id'];
                $value = $answers[$id] ?? null;
                $value = is_array($value) ? array_values(array_filter(array_map(fn ($item): string => trim((string) $item), $value), 'strlen')) : trim((string) $value);
                $empty = $value === '' || $value === [];
                if ($empty) {
                    if ($field['required']) {
                        $errors['answers.'.$id] = "Please answer “{$field['label']}”.";
                    }

                    continue;
                }
                $choices = [...($field['options'] ?? []), ...(! empty($field['other']) ? ['Other'] : [])];
                $wrong = match ($field['type']) {
                    'checkbox' => ! is_array($value) || array_diff($value, $choices) !== [],
                    'radio', 'select' => ! is_string($value) || ! in_array($value, $choices, true),
                    'yesno' => ! in_array($value, ['Yes', 'No'], true),
                    'agree' => $value !== 'Yes',
                    'email' => ! is_string($value) || ! filter_var($value, FILTER_VALIDATE_EMAIL),
                    'date' => ! is_string($value) || ! preg_match('/^\d{4}-\d{2}-\d{2}$/', $value),
                    'number' => ! is_string($value) || ! is_numeric($value),
                    default => ! is_string($value) || mb_strlen($value) > 5000,
                };
                if ($wrong) {
                    $errors['answers.'.$id] = "Check your answer to “{$field['label']}”.";

                    continue;
                }
                $kept[$id] = $value;
                foreach (['__detail' => $field['type'] === 'yesno' && $value === 'Yes', '__other' => in_array('Other', (array) $value, true)] as $suffix => $wanted) {
                    $extra = trim((string) ($answers[$id.$suffix] ?? ''));
                    if ($wanted && $extra !== '') {
                        $kept[$id.$suffix] = mb_substr($extra, 0, 1000);
                    }
                }
            }
        }
        if ($errors) {
            throw ValidationException::withMessages($errors);
        }

        return $kept;
    }

    /**
     * What the form can fill in for this client and visit.
     *
     * @return array<string, string>
     */
    public function prefill(?int $clientId, ?int $appointmentId = null): array
    {
        $client = $clientId ? DB::table('clients')->find($clientId) : null;
        $values = ['today' => now()->toDateString()];
        foreach (['name', ...self::CLIENT_COLUMNS] as $column) {
            if ($client && filled($client->{$column} ?? null)) {
                $values[$column] = (string) $client->{$column};
            }
        }
        if ($appointmentId && ($visit = DB::table('appointments')->where('client_id', $clientId)->find($appointmentId))) {
            $values['service'] = (string) DB::table('services')->where('id', $visit->service_id)->value('name');
            $values['practitioner'] = (string) PractitionerName::displayById((int) $visit->staff_id);
        }

        return $values;
    }

    /**
     * Saves a signed form for a client, marks any request for it as done, and copies new details
     * (such as an emergency contact) into the client's record where it was empty.
     *
     * @param  array{answers?: array<string, mixed>, signed_name: string, signature: string, appointment_id?: int|null}  $data
     */
    public function submit(object $template, int $clientId, array $data, ?int $recordedBy): int
    {
        return DB::transaction(function () use ($template, $clientId, $data, $recordedBy): int {
            $schema = json_decode($template->fields ?? 'null', true) ?: ['sections' => []];
            $answers = $this->answers($schema, $data['answers'] ?? []);
            $appointmentId = $data['appointment_id'] ?? null;
            if ($appointmentId && ! DB::table('appointments')->where('id', $appointmentId)->where('client_id', $clientId)->exists()) {
                throw ValidationException::withMessages(['appointment_id' => 'The visit must belong to this client.']);
            }
            $id = DB::table('consents')->insertGetId([
                'client_id' => $clientId, 'appointment_id' => $appointmentId, 'form_template_id' => $template->id,
                'template_snapshot' => (string) $template->content, 'fields_snapshot' => json_encode($schema), 'answers' => json_encode($answers),
                'version' => $template->version, 'responses' => '', 'signed_name' => $data['signed_name'], 'signature' => $data['signature'],
                'signed_at' => now(), 'recorded_by' => $recordedBy, 'created_at' => now(), 'updated_at' => now(),
            ]);
            DB::table('form_requests')->where('client_id', $clientId)->where('form_template_id', $template->id)->where('status', 'pending')
                ->when($appointmentId, fn ($query) => $query->where(fn ($match) => $match->whereNull('appointment_id')->orWhere('appointment_id', $appointmentId)))
                ->update(['status' => 'signed', 'consent_id' => $id, 'updated_at' => now()]);
            $client = DB::table('clients')->lockForUpdate()->find($clientId);
            $updates = [];
            foreach ($schema['sections'] as $section) {
                foreach ($section['fields'] as $field) {
                    $column = $field['prefill'] ?? null;
                    if (in_array($column, self::CLIENT_COLUMNS, true) && is_string($answers[$field['id']] ?? null) && blank($client->{$column}) && ! isset($updates[$column])) {
                        $updates[$column] = $answers[$field['id']];
                    }
                }
            }
            if (isset($updates['email']) && DB::table('clients')->where('email', $updates['email'])->exists()) {
                unset($updates['email']);
            }
            if ($updates) {
                DB::table('clients')->where('id', $clientId)->update($updates + ['updated_at' => now()]);
            }

            return $id;
        }, 3);
    }

    /**
     * Forms a client still has to fill: forms the clinic asked for, and the consent form of each upcoming visit.
     *
     * @return list<array{template_id: int, name: string, kind: string, appointment_id: int|null, visit: string|null, request_id: int|null}>
     */
    public function pending(int $clientId): array
    {
        $pending = [];
        $requests = DB::table('form_requests')->join('form_templates', 'form_templates.id', '=', 'form_requests.form_template_id')
            ->where('form_requests.client_id', $clientId)->where('form_requests.status', 'pending')->where('form_templates.status', 'active')
            ->get(['form_requests.id', 'form_requests.appointment_id', 'form_templates.id as template_id', 'form_templates.name', 'form_templates.kind']);
        foreach ($requests as $request) {
            $pending[] = ['template_id' => $request->template_id, 'name' => $request->name, 'kind' => $request->kind, 'appointment_id' => $request->appointment_id, 'visit' => null, 'request_id' => $request->id];
        }
        $visits = DB::table('appointments')->join('services', 'services.id', '=', 'appointments.service_id')
            ->join('form_templates', 'form_templates.id', '=', 'services.booking_consent_template_id')
            ->where('appointments.client_id', $clientId)->whereIn('appointments.status', ['confirmed', 'checked_in'])
            ->where('appointments.starts_at', '>=', now()->subDay())->where('form_templates.status', 'active')
            ->whereNotExists(fn ($query) => $query->select(\Illuminate\Support\Facades\DB::raw(1))->from('consents')
                ->whereColumn('consents.appointment_id', 'appointments.id')->whereColumn('consents.form_template_id', 'form_templates.id'))
            ->orderBy('appointments.starts_at')
            ->get(['appointments.id', 'appointments.starts_at', 'services.name as service', 'form_templates.id as template_id', 'form_templates.name', 'form_templates.kind']);
        foreach ($visits as $visit) {
            if (collect($pending)->contains(fn (array $item): bool => $item['template_id'] === $visit->template_id && in_array($item['appointment_id'], [null, $visit->id], true))) {
                continue;
            }
            $pending[] = ['template_id' => $visit->template_id, 'name' => $visit->name, 'kind' => $visit->kind, 'appointment_id' => $visit->id, 'visit' => $visit->service.' · '.\Carbon\CarbonImmutable::parse($visit->starts_at)->format('D, M j g:i A'), 'request_id' => null];
        }

        return $pending;
    }

    /**
     * Ready-made forms to start from.
     *
     * @return array<string, array{name: string, kind: string, content: string, fields: array<string, mixed>}>
     */
    public static function starters(): array
    {
        $q = static fn (string $id, string $type, string $label, string $width = 'full', bool $required = false, array $extra = []): array => ['id' => $id, 'type' => $type, 'label' => $label, 'width' => $width, 'required' => $required] + $extra;

        return [
            'intake' => [
                'name' => 'Client Intake & Consent Form', 'kind' => 'intake',
                'content' => "I confirm that all information provided is true and accurate. I understand that the results may vary depending on individual skin condition and lifestyle factors. I confirm that I have read and understood the relevant treatment information, aftercare instructions, and consent to proceed (RF treatments may cause redness, irritation, sensitivity and mild swelling or breakouts).\n\n*All sales are final, no refunds.*",
                'fields' => ['sections' => [
                    ['title' => 'Client’s Information', 'fields' => [
                        $q('full_name', 'text', 'Full name', 'full', true, ['prefill' => 'name']),
                        $q('birth_date', 'date', 'Date of birth', 'half', true, ['prefill' => 'birth_date']),
                        $q('phone', 'phone', 'Phone', 'half', true, ['prefill' => 'phone']),
                        $q('address', 'text', 'Address', 'full', false, ['prefill' => 'address']),
                        $q('email', 'email', 'E-mail', 'half', true, ['prefill' => 'email']),
                        $q('occupation', 'text', 'Occupation', 'half', false, ['prefill' => 'occupation']),
                        $q('emergency_name', 'text', 'Emergency contact name', 'half', false, ['prefill' => 'emergency_name']),
                        $q('emergency_phone', 'phone', 'Emergency contact number', 'half', false, ['prefill' => 'emergency_phone']),
                    ]],
                    ['title' => 'Medical History', 'fields' => [
                        $q('physician', 'yesno', 'Are you currently under the care of a physician?', 'full', true, ['detail' => 'If yes, for what?']),
                        $q('medication', 'yesno', 'Are you currently taking medication, antibiotics or birth control?', 'full', true, ['detail' => 'If yes, for what?']),
                        $q('pregnant', 'yesno', 'Are you currently pregnant?', 'half', true),
                        $q('filler', 'textarea', 'Have you had filler or Botox within the past 3 months? If yes, where and when?', 'full'),
                    ]],
                    ['title' => 'Type of Treatment', 'fields' => [
                        $q('treatment', 'checkbox', 'Which treatment are you here for?', 'full', true, ['options' => ['Laser removal', 'Hydrafacial', 'Microneedling', 'RF Treatment'], 'other' => true]),
                    ]],
                ]],
            ],
            'consent' => [
                'name' => 'Treatment consent', 'kind' => 'consent',
                'content' => "I understand the treatment, its expected results and possible side effects, and I have had the chance to ask questions. I consent to proceed.",
                'fields' => ['sections' => [['title' => 'About today', 'fields' => [
                    $q('treatment', 'text', 'Treatment', 'half', true, ['prefill' => 'service']),
                    $q('practitioner', 'text', 'Practitioner', 'half', false, ['prefill' => 'practitioner']),
                    $q('allergies', 'yesno', 'Do you have any allergies?', 'full', true, ['detail' => 'Please list them']),
                ]]]],
            ],
            'blank' => ['name' => '', 'kind' => 'other', 'content' => '', 'fields' => ['sections' => [['title' => '', 'fields' => []]]]],
        ];
    }
}
