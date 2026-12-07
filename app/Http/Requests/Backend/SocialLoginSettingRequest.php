<?php

namespace App\Http\Requests\Backend;

use App\Services\ShopSettings;
use Illuminate\Foundation\Http\FormRequest;

class SocialLoginSettingRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * A switch left off is not posted at all, so every field is optional.
     *
     * @return array<string, array<int, string>>
     */
    public function rules(): array
    {
        return array_map(fn () => ['nullable', 'boolean'], ShopSettings::SOCIAL_LOGIN);
    }

    /**
     * @return array<string, bool> keyed as ShopSettings::SOCIAL_LOGIN is
     */
    public function enabled(): array
    {
        $enabled = [];

        foreach (array_keys(ShopSettings::SOCIAL_LOGIN) as $provider) {
            $enabled[$provider] = $this->boolean($provider);
        }

        return $enabled;
    }

    /**
     * Back to the sign-in tab, or the error would sit on a tab that is not open.
     */
    protected function getRedirectUrl(): string
    {
        return route('setting.edit').'#tab-dang-nhap';
    }
}
