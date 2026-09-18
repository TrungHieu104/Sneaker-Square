<?php

namespace App\Http\Controllers\Frontend;

use Illuminate\Support\Str;
use App\Http\Controllers\Controller;
use Illuminate\Http\Request;
use Laravel\Socialite\Facades\Socialite;
use App\Models\UserModel;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Exception;
use Illuminate\Support\Facades\Session;
use Illuminate\Support\Facades\Log;

class LoginGoogle extends Controller
{
    /**
     * Display a listing of the resource.
     */
    public function index()
    {
        //
    }

    /**
     * Show the form for creating a new resource.
     */
    public function create()
    {
        //
    }

    /**
     * Store a newly created resource in storage.
     */
    public function store(Request $request)
    {
        //
    }

    /**
     * Display the specified resource.
     */
    public function show(string $id)
    {
        //
    }

    /**
     * Show the form for editing the specified resource.
     */
    public function edit(string $id)
    {
        //
    }

    /**
     * Update the specified resource in storage.
     */
    public function update(Request $request, string $id)
    {
        //
    }

    /**
     * Remove the specified resource from storage.
     */
    public function destroy(string $id)
    {
        //
    }

    public function redirectToGoogle()
    {
        return Socialite::driver('google')->stateless()->redirect();
    }
        
    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function handleGoogleCallback()
    {
        try {
            $user = Socialite::driver('google')->stateless()->user();
            
            $findUser = UserModel::where('google_id', $user->id)->first();
            $duplicateEmails = UserModel::where('email', $user->email)->whereNull('google_id')->first();

            if ($findUser) {
                // Chỉ cập nhật tên, không ghi đè ảnh user đã tự đổi
                $findUser->name = $user->name;
                $findUser->save();

                Auth::login($findUser);
                return redirect()->intended(route('home.page'));
            } elseif ($duplicateEmails) {
                // Tự động liên kết tài khoản Google với tài khoản đã tồn tại qua email
                $duplicateEmails->google_id = $user->id;
                if (empty($duplicateEmails->user_img) && $user->avatar) {
                    $duplicateEmails->user_img = $user->avatar;
                }
                $duplicateEmails->save();

                Auth::login($duplicateEmails);
                return redirect()->intended(route('home.page'));
            } else {
                $newUser = UserModel::create([
                    'name'      => $user->name,
                    'email'     => $user->email,
                    'google_id' => $user->id,
                    'user_img'  => $user->avatar,   // ← lưu avatar
                    'password'  => Hash::make('SneakerSquare@#')
                ]);
                Auth::login($newUser);
                return redirect()->intended(route('home.page'));
            } 
        } catch (Exception $e) {
            Log::error('Google Login Error: ' . $e->getMessage(), [
                'file' => $e->getFile(),
                'line' => $e->getLine()
            ]);

            Session::flash('iconMessage', 'error');
            return redirect(route('user.login'))
                ->with('message', 'Đăng nhập Google thất bại: ' . $e->getMessage());
        }
    }
}