<?php
// app/Http/Controllers/Auth/LoginController.php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoginController extends Controller
{
    public function showLoginForm()
    {
        return view('auth.login');
    }

    public function login(Request $request)
    {
        $request->validate([
            'full_name' => 'required|string|max:200',
            'password' => 'required',
        ]);

        $remember = $request->boolean('remember');
        $fullName = trim($request->input('full_name'));

        $matchingUser = null;

        foreach (User::with(['jobseeker', 'profile'])->get() as $user) {
            if (!$this->matchesName($user, $fullName)) {
                continue;
            }

            if (Auth::attempt(['email' => $user->email, 'password' => $request->input('password')], $remember)) {
                $matchingUser = $user;
                break;
            }
        }

        if ($matchingUser) {
            $request->session()->regenerate();

            $user = Auth::user();

            // Check if user is active (inactive accounts are deactivated/banned)
            if ($user->status === 'inactive') {
                Auth::logout();
                $request->session()->invalidate();
                $request->session()->regenerateToken();
                return back()->withErrors([
                    'first_name' => 'Your account is inactive. Please contact support.',
                ]);
            }

            // Check if user is pending approval (jobseekers and employers are permitted to log in while unapproved)
            if (!in_array($user->role, ['jobseeker', 'employer'])) {
                if ($user->status === 'pending' || !$user->is_approved) {
                    Auth::logout();
                    $request->session()->invalidate();
                    $request->session()->regenerateToken();
                    return back()->withErrors([
                        'first_name' => ($user->role === 'trainer')
                            ? 'Your trainer account is pending Administrator approval. Please contact the DMDP administrator.'
                            : 'Your account is pending approval.',
                    ]);
                }
            }

            // Route each role to its own dedicated dashboard
            switch ($user->role) {
                case 'admin':
                case 'supervisor':
                case 'pesd_supervisor':
                    return redirect('/admin/dashboard');
                case 'jpo':
                    return redirect('/jpo/dashboard');
                case 'trainer':
                    return redirect('/trainer/dashboard');
                case 'employer':
                    return redirect('/employer/home');
                case 'jobseeker':
                    return redirect('/jobseeker/home');
                default:
                    return redirect('/');
            }
        }

        return back()->withErrors([
            'first_name' => 'The provided credentials do not match our records.',
        ]);
    }

    private function matchesName(User $user, string $fullName): bool
    {
        $fullName = $this->normalizeName($fullName);

        if ($user->jobseeker) {
            $jobseekerFirst = $this->normalizeName($user->jobseeker->first_name ?? '');
            $jobseekerLast = $this->normalizeName($user->jobseeker->last_name ?? '');

            if ($jobseekerFirst . ' ' . $jobseekerLast === $fullName) {
                return true;
            }
        }

        if ($user->profile && !empty($user->profile->full_name)) {
            $profileFullName = $this->normalizeName($user->profile->full_name);

            if ($profileFullName === $fullName) {
                return true;
            }

            $nameParts = explode(' ', $fullName);
            $firstName = $this->normalizeName($nameParts[0] ?? '');
            $lastName = $this->normalizeName(end($nameParts));

            if (str_starts_with($profileFullName, $firstName . ' ') && str_ends_with($profileFullName, ' ' . $lastName)) {
                return true;
            }
        }

        return false;
    }

    private function normalizeName(?string $name): string
    {
        return mb_strtolower(trim(preg_replace('/\s+/', ' ', $name ?? '') ?? ''));
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login');
    }
}
