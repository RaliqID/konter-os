<?php

namespace App\Modules\Sales\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Kontrak masuk void/refund reversal penjualan (D-019 · permissions.md §D).
 */
final class VoidSaleRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user() !== null;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:5', 'max:255'],
            'approver_user_id' => ['nullable', 'uuid'],
            'note' => ['nullable', 'string', 'max:500'],
            'device_id' => ['nullable', 'string', 'max:100'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'reason.required' => 'Alasan pembatalan/reversal wajib diisi.',
            'reason.min' => 'Alasan pembatalan/reversal minimal 5 karakter.',
            'approver_user_id.uuid' => 'ID penyetuju (approver) tidak valid.',
        ];
    }
}
