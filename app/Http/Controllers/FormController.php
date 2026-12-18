<?php

namespace App\Http\Controllers;

use App\Services\BookingDocuments;
use App\Services\BranchContext;
use App\Services\BranchDB as DB;
use App\Services\BranchValidation;
use App\Services\ClinicAccess;
use App\Services\ClinicBrand;
use App\Services\FormSchema;
use App\Services\SignatureInk;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;

/**
 * Clinic forms built from questions: staff design them, fill them with a client, ask a client to fill
 * one in their account, and open or print what was signed.
 */
class FormController extends Controller
{
    public function __construct(private ClinicAccess $access, private FormSchema $forms, private BranchContext $context) {}

    public function index(Request $request): JsonResponse
    {
        $this->access->authorize($request->user(), 'form_templates');
        $signed = DB::table('consents')->selectRaw('form_template_id, count(*) as total')->groupBy('form_template_id')->pluck('total', 'form_template_id');
        $forms = DB::table('form_templates')->orderByRaw("status = 'active' desc")->orderBy('name')->get()->map(function (object $form) use ($signed): array {
            $schema = json_decode($form->fields ?? 'null', true) ?: ['sections' => []];

            return [
                'id' => $form->id, 'name' => $form->name, 'kind' => $form->kind, 'status' => $form->status, 'version' => $form->version,
                'questions' => collect($schema['sections'])->sum(fn (array $section): int => collect($section['fields'])->whereNotIn('type', ['heading', 'note'])->count()),
                'sections' => count($schema['sections']), 'has_terms' => filled($form->content), 'signed' => (int) ($signed[$form->id] ?? 0),
                'used_by' => DB::table('services')->where('booking_consent_template_id', $form->id)->pluck('name'),
            ];
        });

        return response()->json([
            'forms' => $forms, 'types' => FormSchema::TYPES, 'prefill' => FormSchema::PREFILL,
            'brand' => ClinicBrand::card($this->context->branchId), 'starters' => FormSchema::starters(),
        ]);
    }

    public function show(Request $request, int $id): JsonResponse
    {
        $this->access->authorize($request->user(), 'form_templates');

        return response()->json(['form' => $this->template($id)]);
    }

    public function save(Request $request, ?int $id = null): JsonResponse
    {
        $this->access->authorize($request->user(), 'form_templates', $id ? 'edit' : 'create');
        $data = $request->validate([
            'name' => 'required|string|max:255', 'kind' => ['required', Rule::in(['intake', 'consent', 'aftercare', 'other'])],
            'content' => 'nullable|string|max:20000', 'status' => ['required', Rule::in(['active', 'inactive'])], 'fields' => 'present|array',
        ]);
        $fields = $this->forms->clean($data['fields']);
        $values = ['name' => $data['name'], 'kind' => $data['kind'], 'content' => (string) ($data['content'] ?? ''), 'status' => $data['status'], 'fields' => json_encode($fields), 'updated_at' => now()];
        if ($id) {
            $existing = DB::table('form_templates')->find($id);
            abort_unless($existing, 404);
            $changed = $existing->content !== $values['content'] || json_decode($existing->fields ?? 'null', true) !== $fields;
            DB::table('form_templates')->where('id', $id)->update($values + ['version' => $existing->version + ($changed ? 1 : 0)]);
        } else {
            $id = DB::table('form_templates')->insertGetId($values + ['version' => 1, 'created_at' => now()]);
        }
        $this->access->audit($request->user(), 'saved', 'form_templates', $id);

        return response()->json(['message' => 'Form saved.', 'id' => $id]);
    }

    /** The form ready to fill for a client, with what is already known filled in. */
    public function fill(Request $request, int $id): JsonResponse
    {
        $this->access->authorize($request->user(), 'consents', 'create');
        $data = $request->validate([
            'client_id' => ['required', 'integer', BranchValidation::exists('clients')],
            'appointment_id' => ['nullable', 'integer', BranchValidation::exists('appointments')],
        ]);
        $form = $this->template($id);
        abort_unless($form['status'] === 'active', 422, 'This form is switched off. Turn it on under Forms & consent first.');

        return response()->json([
            'form' => $form, 'brand' => ClinicBrand::card($this->context->branchId),
            'prefill' => $this->forms->prefill((int) $data['client_id'], isset($data['appointment_id']) ? (int) $data['appointment_id'] : null),
        ]);
    }

    public function sign(Request $request, int $id): JsonResponse
    {
        $this->access->authorize($request->user(), 'consents', 'create');
        $data = $request->validate([
            'client_id' => ['required', 'integer', BranchValidation::exists('clients')],
            'appointment_id' => ['nullable', 'integer', BranchValidation::exists('appointments')],
            'version' => 'required|integer', 'answers' => 'nullable|array', 'signed_name' => 'required|string|max:255',
            'signature' => ['bail', 'required', 'string', 'max:'.SignatureInk::MAX_LENGTH, new SignatureInk], 'acknowledged' => 'accepted',
        ], ['signature.required' => 'Ask the client to sign in the box.', 'acknowledged.accepted' => 'The client must tick that the answers are true.']);
        $template = DB::table('form_templates')->where('status', 'active')->find($id);
        abort_unless($template, 422, 'This form is switched off.');
        if ((int) $data['version'] !== (int) $template->version) {
            abort(409, 'This form was changed while it was open. Close it and open it again.');
        }
        $consent = $this->forms->submit($template, (int) $data['client_id'], $data, $request->user()->id);
        $this->access->audit($request->user(), 'signed', 'consents', $consent);

        return response()->json(['message' => 'Form signed and saved to the client’s file.', 'id' => $consent]);
    }

    /** Asks a client to fill a form from their account before the visit. */
    public function ask(Request $request, int $id): JsonResponse
    {
        $this->access->authorize($request->user(), 'consents', 'create');
        $data = $request->validate([
            'client_id' => ['required', 'integer', BranchValidation::exists('clients')],
            'appointment_id' => ['nullable', 'integer', BranchValidation::exists('appointments')],
        ]);
        abort_unless(DB::table('form_templates')->where('status', 'active')->where('id', $id)->exists(), 422, 'This form is switched off.');
        $match = ['client_id' => $data['client_id'], 'form_template_id' => $id, 'status' => 'pending', 'appointment_id' => $data['appointment_id'] ?? null];
        if (! DB::table('form_requests')->where($match)->exists()) {
            DB::table('form_requests')->insert($match + ['requested_by' => $request->user()->id, 'created_at' => now(), 'updated_at' => now()]);
        }
        $account = DB::table('clients')->where('id', $data['client_id'])->value('customer_account_id');

        return response()->json(['message' => $account ? 'Sent. The client sees it in their account.' : 'Saved. The client sees it after they make an account with the same email.']);
    }

    /** A signed form exactly as it was signed. */
    public function signed(Request $request, int $id): JsonResponse
    {
        $this->access->authorize($request->user(), 'consents');

        return response()->json($this->signedForm($id));
    }

    public function pdf(Request $request, int $id, BookingDocuments $documents): Response
    {
        $this->access->authorize($request->user(), 'consents');
        $signed = $this->signedForm($id);

        return $documents->pdf('pdf.signed-form', $signed + ['clinic' => ['footer' => null] + $documents->clinic(), 'signature_image' => SignatureInk::svgDataUri($signed['signature'])], 'aroma-form-'.$id);
    }

    /** @return array<string, mixed> */
    private function template(int $id): array
    {
        $form = DB::table('form_templates')->find($id);
        abort_unless($form, 404);

        return [
            'id' => $form->id, 'name' => $form->name, 'kind' => $form->kind, 'status' => $form->status, 'version' => $form->version,
            'content' => (string) $form->content, 'fields' => json_decode($form->fields ?? 'null', true) ?: ['sections' => []],
        ];
    }

    /** @return array<string, mixed> */
    private function signedForm(int $id): array
    {
        $consent = DB::table('consents')->find($id);
        abort_unless($consent, 404);
        $template = DB::table('form_templates')->find($consent->form_template_id);
        $client = DB::table('clients')->find($consent->client_id);

        return [
            'id' => $consent->id,
            'form' => ['name' => $template?->name ?? 'Signed form', 'kind' => $template?->kind, 'content' => (string) $consent->template_snapshot, 'fields' => json_decode($consent->fields_snapshot ?? 'null', true) ?: ['sections' => []]],
            'answers' => json_decode($consent->answers ?? 'null', true) ?: [], 'responses' => (string) $consent->responses,
            'signature' => $consent->signature, 'signed_name' => $consent->signed_name, 'signed_at' => (string) $consent->signed_at,
            'version' => $consent->version, 'online' => $consent->recorded_by === null, 'client' => ['id' => $client->id, 'name' => $client->name],
            'appointment_id' => $consent->appointment_id, 'brand' => ClinicBrand::card($this->context->branchId),
        ];
    }
}
