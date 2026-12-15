<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Throwable;

/**
 * Self-service "Forgot password" for customer accounts. Agents and staff are reset by HQ instead
 * (Manage → Agents), so the broker only ever finds active customers.
 */
class PasswordResetController extends Controller
{
    /** Only these accounts can reset by email. */
    private const SCOPE = ['role' => 'customer', 'status' => 'active'];

    /** Same answer whether or not the email exists, so the form cannot be used to find accounts. */
    private const SENT = 'If that email belongs to a customer account, a reset link is on its way. Check your inbox (and spam folder).';

    public function request()
    {
        return view('auth.forgot-password');
    }

    public function email(Request $request)
    {
        $data = $request->validate(['email' => ['required', 'email', 'max:190']]);

        try {
            $status = Password::sendResetLink(['email' => $data['email']] + self::SCOPE);
        } catch (Throwable $e) {
            // Mail provider down: tell the user the same thing, keep the reason for us.
            Log::warning('password.reset_link_failed', ['error' => $e->getMessage()]);
            $status = null;
        }

        if ($status === Password::RESET_LINK_SENT) {
            Log::info('password.reset_link_sent', ['email_hash' => hash('sha256', Str::lower($data['email']))]);
        }

        return back()->with('status', self::SENT);
    }

    public function edit(Request $request, string $token)
    {
        return view('auth.reset-password', ['token' => $token, 'email' => (string) $request->query('email')]);
    }

    public function update(Request $request)
    {
        $data = $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'email', 'max:190'],
            'password' => ['required', 'string', 'min:8', 'confirmed'],
        ]);

        $status = Password::reset(
            ['email' => $data['email'], 'password' => $data['password'], 'password_confirmation' => $request->input('password_confirmation'), 'token' => $data['token']] + self::SCOPE,
            function (User $user, string $password) {
                DB::transaction(function () use ($user, $password) {
                    // `password` is cast as hashed. A new remember token kills "remember me" cookies,
                    // and dropping the sessions signs out every other device.
                    $user->forceFill(['password' => $password, 'remember_token' => Str::random(60)])->save();
                    DB::table(config('session.table', 'sessions'))->where('user_id', $user->id)->delete();
                });

                event(new PasswordReset($user));
                Log::info('password.reset_by_email', ['user_id' => $user->id]);
            },
        );

        if ($status !== Password::PASSWORD_RESET) {
            return back()->withInput($request->only('email'))
                ->withErrors(['email' => 'This reset link is invalid or has expired. Ask for a new one.']);
        }

        return redirect()->route('login')->with('status', 'Your password has been changed. Sign in with your new password.');
    }
}
