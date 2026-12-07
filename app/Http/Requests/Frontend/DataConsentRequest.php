<?php

namespace App\Http\Requests\Frontend;

use Illuminate\Foundation\Http\FormRequest;

class DataConsentRequest extends FormRequest
{
    public const ALL = 'all';

    public const NECESSARY = 'necessary';

    public const CUSTOM = 'custom';

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'choice' => ['required', 'in:'.self::ALL.','.self::NECESSARY.','.self::CUSTOM],
            'analytics' => ['nullable', 'in:1'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'choice.required' => 'Vui lòng chọn một cách thu thập thông tin.',
            'choice.in' => 'Lựa chọn thu thập thông tin không hợp lệ.',
            'analytics.in' => 'Lựa chọn gợi ý sản phẩm và thống kê không hợp lệ.',
        ];
    }

    public function allowsAnalytics(): bool
    {
        return match ($this->input('choice')) {
            self::ALL => true,
            self::CUSTOM => $this->input('analytics') === '1',
            default => false,
        };
    }
}
