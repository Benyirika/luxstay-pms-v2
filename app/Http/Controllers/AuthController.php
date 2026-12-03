<?php

namespace App\Http\Controllers;

use App\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class AuthController extends Controller
{
    public function showLogin(): View|RedirectResponse
    {
        if (Auth::check()) {
            return $this->redirectByRole(Auth::user());
        }

        return view('auth.login');
    }

    public function login(Request $request): RedirectResponse
    {
        $credentials = $request->validate([
            'email'    => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $emailLower = strtolower(trim($credentials['email']));

        // Rechazar credenciales heredadas de Arequipa (sede descontinuada)
        if (str_contains($emailLower, 'arequipa')) {
            return back()
                ->withErrors(['email' => 'Credenciales no válidas o sede deshabilitada.'])
                ->onlyInput('email');
        }

        $userAgent = strtolower($request->userAgent() ?? '');
        $isMobile = str_contains($userAgent, 'android')
            || str_contains($userAgent, 'iphone')
            || str_contains($userAgent, 'ipad')
            || str_contains($userAgent, 'mobile');

        // En móvil no persistir sesión larga para exigir login al abrir la app
        $remember = $isMobile ? false : $request->boolean('remember');

        if (!Auth::attempt(['email' => $emailLower, 'password' => $credentials['password'], 'is_active' => true], $remember)) {
            return back()
                ->withErrors(['email' => 'Credenciales incorrectas o cuenta desactivada.'])
                ->onlyInput('email');
        }

        /** @var User $user */
        $user = User::with(['branch', 'roles'])->findOrFail(Auth::id());

        // Validar que el usuario no pertenezca a una sucursal inactiva o Arequipa
        if ($user->branch && (!$user->branch->is_active || str_contains(mb_strtolower($user->branch->name), 'arequipa'))) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()
                ->withErrors(['email' => 'Credenciales no válidas: esta sede no está operativa.'])
                ->onlyInput('email');
        }

        // Bloquear acceso de Administración y Recepción desde teléfonos móviles
        if ($isMobile && ($user->hasRole('admin') || $user->hasRole('recepcion'))) {
            Auth::logout();
            $request->session()->invalidate();
            $request->session()->regenerateToken();

            return back()
                ->withErrors([
                    'email' => 'Dispositivo no permitido: Administración y Recepción solo pueden operar desde computadoras de escritorio autorizadas.',
                ])
                ->onlyInput('email');
        }

        $request->session()->regenerate();
        $request->session()->save();

        return $this->redirectByRole($user);
    }

    public function logout(Request $request): RedirectResponse
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        $request->session()->save();

        return redirect()->route('login');
    }

    private function redirectByRole($user): RedirectResponse
    {
        if ($user->hasRole('admin')) {
            return redirect()->route('admin.dashboard');
        }

        if ($user->hasRole('recepcion')) {
            return redirect()->route('reception.dashboard');
        }

        return redirect()->route('housekeeping.index');
    }
}