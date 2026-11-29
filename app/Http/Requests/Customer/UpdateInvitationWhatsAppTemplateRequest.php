<?php

namespace App\Http\Requests\Customer;

use Illuminate\Foundation\Http\FormRequest;

class UpdateInvitationWhatsAppTemplateRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->attributes->has('customerInvitation');
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, array<mixed>>
     */
    public function rules(): array
    {
        return [
            'whatsapp_greeting' => ['required', 'string', 'max:100'],
            'whatsapp_description' => ['required', 'string', 'max:1500'],
        ];
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'whatsapp_greeting' => $this->string('whatsapp_greeting')->trim()->toString(),
            'whatsapp_description' => $this->string('whatsapp_description')->trim()->toString(),
        ]);
    }
}
