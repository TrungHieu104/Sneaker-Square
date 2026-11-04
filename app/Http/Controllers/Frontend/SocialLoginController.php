<?php

namespace App\Http\Controllers\Frontend;

use App\Actions\LogOutCustomerAction;
use App\Actions\SignInWithProviderAction;
use App\Exceptions\SocialSignInRefused;
use App\Http\Controllers\Controller;
use App\Services\ShopSettings;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Session;
use Laravel\Socialite\Facades\Socialite;
use Laravel\Socialite\Two\AbstractProvider;
use Symfony\Component\HttpFoundation\RedirectResponse as ProviderRedirect;
use Throwable;

/**
 * Sign-in through Google or Facebook. The two differ only in the column that
 * remembers the account, whether the provider keeps state between the two
 * legs, and the wording shown when it fails.
 */
class SocialLoginController extends Controller
{
    private const PROVIDERS = [
        'google' => [
            'column' => 'google_id',
            'label' => 'Google',
            'stateless' => false,
        ],
        'facebook' => [
            'column' => 'facebook_id',
            'label' => 'Facebook',
            'stateless' => true,
        ],
    ];

    public function __construct(private readonly ShopSettings $settings) {}

    public function redirect(string $provider): ProviderRedirect
    {
        if (! $this->settings->socialLoginEnabled($provider)) {
            return $this->switchedOff($provider);
        }

        return $this->driver($provider)->redirect();
    }

    /**
     * Refused here as well as on the way out: a customer who left for the
     * provider before the switch went off would otherwise still get in.
     */
    public function callback(string $provider, SignInWithProviderAction $signIn): RedirectResponse
    {
        $config = self::PROVIDERS[$provider];

        if (! $this->settings->socialLoginEnabled($provider)) {
            return $this->switchedOff($provider);
        }

        try {
            $user = $signIn->execute($config, $this->driver($provider)->user());

            if ($user->isDisabled()) {
                return $this->backToLogin(LogOutCustomerAction::DISABLED_MESSAGE);
            }

            Auth::login($user);

            return redirect()->intended(route('home.page'));
        } catch (SocialSignInRefused $e) {
            return $this->backToLogin($e->getMessage());
        } catch (Throwable $e) {
            report($e);

            return $this->backToLogin('Không đăng nhập được bằng '.$config['label'].', vui lòng thử lại.');
        }
    }

    private function switchedOff(string $provider): RedirectResponse
    {
        return $this->backToLogin('Đăng nhập bằng '.self::PROVIDERS[$provider]['label'].' đang tạm tắt, vui lòng đăng nhập bằng email và mật khẩu.');
    }

    private function backToLogin(string $message): RedirectResponse
    {
        Session::flash('iconMessage', 'error');

        return redirect()->route('user.login')->with('message', $message);
    }

    private function driver(string $provider): AbstractProvider
    {
        /** @var AbstractProvider $driver */
        $driver = Socialite::driver($provider);

        return self::PROVIDERS[$provider]['stateless'] ? $driver->stateless() : $driver;
    }
}
