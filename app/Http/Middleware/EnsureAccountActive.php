<?php

namespace App\Http\Middleware;

use App\Actions\LogOutCustomerAction;
use App\Models\UserModel;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Symfony\Component\HttpFoundation\Response;

/**
 * A customer account disabled while signed in stops working on its next
 * request, rather than whenever its session happens to end. Staff are left to
 * the admin area's own checks, which turn them away in that area's terms.
 */
class EnsureAccountActive
{
    public function __construct(private readonly LogOutCustomerAction $logOut) {}

    /**
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $user = Auth::guard('web')->user();

        if ($user instanceof UserModel && (int) $user->user_role !== 1 && $user->isDisabled()) {
            $this->logOut->execute();

            return redirect()->route('user.login')->with([
                'iconMessage' => 'error',
                'message' => LogOutCustomerAction::DISABLED_MESSAGE,
            ]);
        }

        return $next($request);
    }
}
