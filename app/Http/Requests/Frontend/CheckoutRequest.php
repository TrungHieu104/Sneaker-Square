<?php

namespace App\Http\Requests\Frontend;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;

/**
 * What checkout still accepts from the browser.
 *
 * Every amount on the order is worked out on the server, so nothing here sets a
 * price. The payment method has to come from the customer, and it has to be one
 * we recognise. The token and the expected figures only ever protect the customer
 * who sends them, from a double click and from a price they did not see.
 */
class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Auth::check();
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'payment' => ['required', 'string', 'in:cod,redirect,payUrl,wallet'],
            'note_customer' => ['nullable', 'string', 'max:1000'],
            'checkout_token' => ['nullable', 'string', 'alpha_num', 'max:64'],
            'expected_goods' => ['nullable', 'integer', 'min:0'],
            'expected_shipping' => ['nullable', 'integer', 'min:0'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'payment.required' => 'Vui lòng chọn phương thức thanh toán.',
            'payment.in' => 'Phương thức thanh toán không hợp lệ.',
            'note_customer.max' => 'Ghi chú không được dài quá 1000 ký tự.',
        ];
    }
}
