<?php

namespace App\Services;

use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

/**
 * The consent form a client signs while booking a treatment online.
 */
class BookingConsent
{
    /**
     * The signed consent from a booking form, ready to save, or null when the treatment has no online form.
     *
     * @return array<string, mixed>|null
     */
    public function fromRequest(Request $request, ?int $templateId): ?array
    {
        $template = $templateId ? BranchDB::table('form_templates')->where('status', 'active')->sharedLock()->find($templateId) : null;
        if (! $template) {
            if ($request->filled('consent_template_id')) {
                throw ValidationException::withMessages(['consent_template_id' => 'The booking form changed. Review the updated details before confirming.']);
            }

            return null;
        }
        $signature = $request->validate([
            'consent_template_id' => ['required', 'integer', 'in:'.$template->id],
            'consent_version' => ['required', 'integer', 'in:'.$template->version],
            'signed_name' => 'required|string|max:255',
            'signature' => ['bail', 'required', 'string', 'max:'.SignatureInk::MAX_LENGTH, new SignatureInk],
            'consent_accepted' => 'accepted',
            'consent_responses' => 'nullable|string|max:20000',
        ], [
            'consent_template_id.*' => 'Review the current consent form for your selected treatment.',
            'consent_version.*' => 'The consent form has changed. Please review and sign its current version.',
            'signed_name.required' => 'Type your full name to sign the consent form.',
            'signature.required' => 'Draw your signature in the box to sign the consent form.',
            'signature.max' => 'The signature has too much detail. Clear the box and sign again.',
            'consent_accepted.accepted' => 'Please confirm you have read and accept the consent form.',
        ]);

        return [
            'form_template_id' => $template->id, 'version' => $template->version, 'template_snapshot' => $template->content,
            'signed_name' => $signature['signed_name'], 'signature' => $signature['signature'], 'signed_at' => now(), 'responses' => $signature['consent_responses'] ?? '',
            'recorded_by' => null, 'created_at' => now(), 'updated_at' => now(),
        ];
    }
}
