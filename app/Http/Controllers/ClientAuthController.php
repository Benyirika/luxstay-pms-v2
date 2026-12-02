<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Laravel\Socialite\Facades\Socialite;

class ClientAuthController extends Controller
{
    public function register(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'name'            => ['required', 'string', 'max:120'],
            'email'           => ['required', 'email', 'max:150', 'unique:users,email'],
            'document_number' => ['required', 'string', 'max:20'],
            'password'        => ['required', 'string', 'min:6', 'confirmed'],
        ]);

        $user = User::create([
            'name'            => $validated['name'],
            'email'           => $validated['email'],
            'document_number' => $validated['document_number'],
            'password'        => Hash::make($validated['password']),
            'is_active'       => true,
        ]);

        $user->assignRole('cliente');
        Auth::login($user);

        return redirect()->route('public.booking')->with('success', "¡Bienvenido a LuxStay, {$user->name}! Tu cuenta ha sido creada.");
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email'    => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        if (!Auth::attempt(['email' => $credentials['email'], 'password' => $credentials['password'], 'is_active' => true], true)) {
            return back()->withErrors(['client_auth' => 'Correo o contraseña incorrectos.']);
        }

        $request->session()->regenerate();

        return redirect()->route('public.booking')->with('success', 'Sesión iniciada correctamente.');
    }

    public function redirectToGoogle(): RedirectResponse
    {
        if (empty(config('services.google.client_id'))) {
            return back()->withErrors(['client_auth' => 'Configura GOOGLE_CLIENT_ID y GOOGLE_CLIENT_SECRET en .env para activar Google OAuth, o regístrate con tu correo aquí abajo.']);
        }

        return Socialite::driver('google')->redirect();
    }

    public function handleGoogleCallback(): RedirectResponse
    {
        $googleUser = Socialite::driver('google')->user();

        $user = User::updateOrCreate(
            ['email' => $googleUser->getEmail()],
            [
                'name'      => $googleUser->getName(),
                'google_id' => $googleUser->getId(),
                'password'  => Hash::make(Str::random(24)),
                'is_active' => true,
            ]
        );

        if (!$user->hasAnyRole(['admin', 'recepcion', 'housekeeping', 'cliente'])) {
            $user->assignRole('cliente');
        }

        Auth::login($user, true);

        return redirect()->route('public.booking')->with('success', "¡Bienvenido {$user->name} vía Google!");
    }
}