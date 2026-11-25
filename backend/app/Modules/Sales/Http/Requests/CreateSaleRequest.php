<?php

namespace App\Modules\Sales\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/**
 * Kontrak masuk penjualan.
 *
 * Harga TIDAK diterima dari klien: `unit_price` dan `unit_cost` selalu diambil
 * server-side dari katalog + stok (mencegah kasir menurunkan harga lewat body).
 * Field seperti `tenant_id`, `branch_id`, `status`, dan `cost_price` ditolak
 * oleh whitelist `array:` di bawah.
 */
final class CreateSaleRequest extends FormRequest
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
            'items' => ['required', 'array', 'min:1', 'max:100'],
            'items.*' => ['array:product_id,qty,line_discount'],
            'items.*.product_id' => ['required', 'uuid'],
            'items.*.qty' => ['required', 'numeric', 'gt:0', 'decimal:0,3'],
            'items.*.line_discount' => ['nullable', 'numeric', 'min:0', 'decimal:0,2'],

            'payment' => ['required', 'array:method,cash_received,reference'],
            'payment.method' => ['required', 'in:cash,qris,transfer,ewallet'],
            'payment.cash_received' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'required_if:payment.method,cash'],
            'payment.reference' => ['nullable', 'string', 'max:100'],

            'customer_id' => ['nullable', 'uuid'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'items.required' => 'Transaksi harus punya minimal satu barang.',
            'items.*.qty.gt' => 'Jumlah barang harus lebih dari nol.',
            'payment.cash_received.required_if' => 'Pembayaran tunai wajib menyertakan uang yang diterima.',
            'payment.method.in' => 'Metode pembayaran hanya boleh: tunai, QRIS, transfer, atau e-wallet.',
        ];
    }
}
