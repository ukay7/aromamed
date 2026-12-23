<?php

namespace App\Http\Requests;

use App\Services\ShopCart;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * One thing put in a cart, on the website or by staff at the desk: what it is, how many, and for a gift card
 * its value and who it is for. The time and person of a treatment are checked by the page that books it.
 */
class CartLineRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(ShopCart::TYPES)],
            'key' => ['nullable', 'regex:/^[a-z0-9]{10}$/'],
            'id' => 'nullable|integer|min:1',
            'quantity' => 'nullable|integer|between:1,20',
            'gift_kind' => 'required_if:type,gift_card|nullable|in:amount,package',
            'gift_amount' => 'required_if:gift_kind,amount|nullable|numeric|between:25,1000',
            'gift_package_id' => 'required_if:gift_kind,package|nullable|integer',
            'recipient_name' => 'required_if:type,gift_card|nullable|string|max:100',
            'recipient_email' => 'nullable|email|max:255',
            'recipient_phone' => 'nullable|string|max:40',
            'message' => 'nullable|string|max:300',
        ];
    }

    /** @return array<string, string> */
    public function messages(): array
    {
        return ['gift_amount.between' => 'A gift card can be worth $25 to $1,000.', 'recipient_name.required_if' => 'Who is the gift card for?'];
    }

    /**
     * The gift card asked for, or nothing when the line is not a gift card.
     *
     * @return array{kind?: string, amount_cents?: int|null, package_id?: int|null, recipient_name?: string, recipient_email?: string|null, recipient_phone?: string|null, message?: string|null}
     */
    public function gift(): array
    {
        $data = $this->validated();
        if ($data['type'] !== 'gift_card') {
            return [];
        }

        return [
            'kind' => $data['gift_kind'], 'amount_cents' => $data['gift_kind'] === 'amount' ? (int) round($data['gift_amount'] * 100) : null,
            'package_id' => $data['gift_kind'] === 'package' ? (int) $data['gift_package_id'] : null, 'recipient_name' => $data['recipient_name'],
            'recipient_email' => $data['recipient_email'] ?? null, 'recipient_phone' => $data['recipient_phone'] ?? null, 'message' => $data['message'] ?? null,
        ];
    }
}
