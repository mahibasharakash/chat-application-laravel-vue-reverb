<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class AuthController extends Controller
{
    public function register(Request $request)
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:60'],
            'email' => ['required', 'email', 'max:255', 'unique:users,email'],
            'password' => ['required', 'string', 'min:8'],
        ]);

        $user = User::create($data); // password is hashed by the User model cast

        Auth::login($user);
        $request->session()->regenerate();

        return response()->json(['id' => $user->id, 'name' => $user->name]);
    }

    public function login(Request $request)
    {
        $credentials = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required'],
        ]);

        if (! Auth::attempt($credentials, true)) {
            throw ValidationException::withMessages([
                'email' => 'That email and password don’t match an account.',
            ]);
        }

        $request->session()->regenerate();

        return response()->json(['id' => Auth::id(), 'name' => Auth::user()->name]);
    }

    /** Step 1: email a reset link. The answer is the same whether or not the account exists. */
    public function forgotPassword(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email']]);

        $status = Password::sendResetLink(['email' => $data['email']]);

        if ($status === Password::RESET_THROTTLED) {
            throw ValidationException::withMessages([
                'email' => 'Please wait a minute before asking for another link.',
            ]);
        }

        return response()->json([
            'message' => 'If that email belongs to an account, we have sent a link to reset the password.',
        ]);
    }

    /** Step 2: the page asks whether the link from the email is still valid before showing the form. */
    public function checkResetToken(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'token' => ['required', 'string'],
        ]);

        $broker = Password::broker();
        $user = $broker->getUser(['email' => $data['email']]);

        return response()->json([
            'valid' => $user !== null && $broker->tokenExists($user, $data['token']),
        ]);
    }

    /** Step 3: set the new password. The token can be used only once and expires after a while. */
    public function resetPassword(Request $request)
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $status = Password::reset($data, function (User $user, string $password) {
            $user->forceFill([
                'password' => Hash::make($password),
                'remember_token' => Str::random(60), // signs out "remember me" sessions on other devices
            ])->save();

            event(new PasswordReset($user));
        });

        if ($status !== Password::PASSWORD_RESET) {
            throw ValidationException::withMessages([
                'email' => 'This reset link is invalid or has expired. Please request a new one.',
            ]);
        }

        return response()->json(['message' => 'Your password has been updated. You can log in now.']);
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return response()->noContent();
    }
}
