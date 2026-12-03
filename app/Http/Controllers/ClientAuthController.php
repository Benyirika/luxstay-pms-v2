<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Laravel\Socialite\Facades\Socialite;

class ClientAuthController extends Controller
{
    public function register(Request $request): RedirectResponse
    {
        $docType = strtoupper($request->input('document_type', 'DNI'));

        $docRules = match ($docType) {
            'DNI'   => ['required', 'regex:/^[0-9]{8}$/'],
            default => ['required', 'regex:/^[A-Za-z0-9]{6,12}$/'],
        };

        $validated = $request->validate([
            'name'            => ['required', 'string', 'min:4', 'max:120'],
            'document_type'   => ['required', Rule::in(['DNI', 'PASAPORTE', 'CE'])],
            'document_number' => $docRules,
            'nationality'     => ['required', 'string', 'min:3', 'max:80'],
            'email'           => ['required', 'email', 'max:150', 'unique:users,email'],
            'password'        => ['required', 'string', 'min:6', 'confirmed'],
        ], [
            'document_number.regex' => $docType === 'DNI'
                ? 'El DNI peruano debe tener exactamente 8 dígitos numéricos.'
                : 'El Pasaporte o Carné de Extranjería debe tener entre 6 y 12 caracteres alfanuméricos.',
        ]);

        // Guardar en sesión tipo y nacionalidad para bloquearlos en el paso 4
        $request->session()->put('client_doc_type', $validated['document_type']);
        $request->session()->put('client_nationality', trim($validated['nationality']));

        $user = User::create([
            'name'            => trim($validated['name']),
            'email'           => strtolower(trim($validated['email'])),
            'document_number' => strtoupper(trim($validated['document_number'])),
            'password'        => Hash::make($validated['password']),
            'is_active'       => true,
        ]);

        $user->assignRole('cliente');
        Auth::login($user);

        $resumeStep4 = $this->cameFromStep4($request);

        return redirect()->route('public.booking', $resumeStep4 ? ['resume_step' => 4] : [])
            ->with('success', $resumeStep4
                ? "¡Bienvenido {$user->name}! Tu cuenta fue creada. Completa el Paso 4 para enviar tu reserva."
                : "¡Bienvenido {$user->name}! Tu cuenta fue creada. Elige tu sede y fechas para comenzar.");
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

        $resumeStep4 = $this->cameFromStep4($request);

        return redirect()->route('public.booking', $resumeStep4 ? ['resume_step' => 4] : [])
            ->with('success', $resumeStep4
                ? 'Sesión iniciada correctamente. Continuamos en el Paso 4.'
                : 'Sesión iniciada correctamente. Selecciona tu sede y fechas para reservar.');
    }

    public function redirectToGoogle(Request $request): RedirectResponse
    {
        if (empty(config('services.google.client_id'))) {
            return back()->withErrors(['client_auth' => 'Configura GOOGLE_CLIENT_ID y GOOGLE_CLIENT_SECRET en .env para activar Google OAuth, o regístrate con tu correo aquí abajo.']);
        }

        if ($this->cameFromStep4($request)) {
            $request->session()->put('oauth_resume_step4', true);
        } else {
            $request->session()->forget('oauth_resume_step4');
        }

        return Socialite::driver('google')->redirect();
    }

    public function handleGoogleCallback(Request $request): RedirectResponse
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

        $resumeStep4 = (bool) $request->session()->pull('oauth_resume_step4', false);

        return redirect()->route('public.booking', $resumeStep4 ? ['resume_step' => 4] : [])
            ->with('success', $resumeStep4
                ? "¡Bienvenido {$user->name} vía Google! Continuamos en el Paso 4."
                : "¡Bienvenido {$user->name} vía Google! Elige tu sede y fechas para comenzar.");
    }

    private function cameFromStep4(Request $request): bool
    {
        if ($request->boolean('from_step4') || (int) $request->input('resume_step') === 4) {
            return true;
        }

        $previousUrl = url()->previous();

        return str_contains($previousUrl, 'resume_step=4');
    }
}