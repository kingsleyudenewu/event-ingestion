<?php

namespace App\Http\Requests;

use App\Models\Tenant;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\Exceptions\HttpResponseException;

class StoreEventRequest extends FormRequest
{
    public ?Tenant $tenant = null;

    /**
     * Determine if the user is authorized to make this request.
     */
    public function authorize(): bool
    {
        return true;
    }

    /**
     * Get the validation rules that apply to the request.
     *
     * @return array<string, \Illuminate\Contracts\Validation\ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'tenant_key' => ['required', 'string', 'max:50'],
            'device_uid' => ['required', 'string', 'max:50'],
            'event_uid' => ['required', 'string', 'max:100'],
            'type' => ['required', 'string', 'max:50', 'alpha_dash'],
            'occurred_at' => ['required', 'date', 'before_or_equal:now'],
            'payload' => ['required', 'array'],
        ];
    }

    /**
     * Get custom messages for validator errors.
     *
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'tenant_key.required' => 'Tenant key is required.',
            'device_uid.required' => 'Device UID is required.',
            'event_uid.required' => 'Event UID is required.',
            'type.alpha_dash' => 'Event type may only contain letters, numbers, dashes, and underscores.',
            'occurred_at.before_or_equal' => 'Event cannot occur in the future.',
            'payload.required' => 'Event payload is required.',
        ];
    }

    /**
     * Configure the validator instance.
     */
    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator) {
            if ($validator->errors()->isEmpty()) {
                $this->tenant = Tenant::findByKey($this->input('tenant_key'));

                if (!$this->tenant) {
                    $validator->errors()->add(
                        'tenant_key',
                        'Invalid or inactive tenant.'
                    );
                }
            }
        });
    }

    /**
     * Handle a failed validation attempt.
     */
    protected function failedValidation(Validator $validator): void
    {
        throw new HttpResponseException(
            response()->json([
                'success' => false,
                'message' => 'Validation failed.',
                'errors' => $validator->errors(),
            ], 422)
        );
    }

    /**
     * Get validated tenant (resolved during validation).
     */
    public function getTenant(): Tenant
    {
        return $this->tenant;
    }
}
