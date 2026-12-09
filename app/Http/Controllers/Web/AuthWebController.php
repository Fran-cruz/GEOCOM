<?php

namespace App\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rule;
use Inertia\Inertia;

class AuthWebController extends Controller
{
    public function showLogin()
    {
        return Inertia::render('Auth/Login');
    }

    public function login(Request $request)
    {
        $data = $request->validate([
            'email' => ['required', 'email'],
            'password' => ['required', 'string'],
        ]);

        $user = User::with(['roles' => fn ($query) => $query->wherePivot('activo', true)])
            ->where('email', $data['email'])
            ->first();
        $allowed = $user?->roles->pluck('nombre')->intersect(['admin', 'supervisor', 'contabilidad'])->isNotEmpty();

        if (! $user || ! Hash::check($data['password'], $user->password) || ! $allowed) {
            return back()->withErrors(['email' => 'El correo o la contraseña no son correctos.'])
                ->onlyInput('email');
        }

        Auth::login($user, true);
        $request->session()->regenerate();
        $request->session()->put('local_api_token', $user->createToken('web-local')->plainTextToken);

        return redirect('/dashboard')->with('success', 'Bienvenido a GESTCOM, '.$user->name.'.');
    }

    public function logout(Request $request)
    {
        Auth::logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();

        return redirect('/login')->with('success', 'Tu sesión se cerró correctamente.');
    }

    public function updateProfile(Request $request)
    {
        $user = $request->user();
        $emailChanged = strcasecmp((string) $request->input('correo'), (string) $user->email) !== 0;
        $data = $request->validate([
            'nombre' => ['required', 'string', 'min:2', 'max:100'],
            'correo' => ['required', 'email', 'max:254', Rule::unique('users', 'email')->ignore($user->id)],
            'telefono' => ['nullable', 'string', 'max:20'],
            'contrasena_actual' => ['nullable', 'string', Rule::requiredIf($emailChanged)],
        ], ['contrasena_actual.required' => 'Ingresa tu contraseña actual para cambiar el correo.']);

        if ($emailChanged && ! Hash::check($data['contrasena_actual'] ?? '', $user->password)) {
            return back()->withErrors(['contrasena_actual' => 'La contraseña actual es incorrecta.']);
        }

        $user->name = $data['nombre'];
        $user->email = $data['correo'];
        if ($user->tieneRol('conductor')) {
            $user->conductor?->update(['telefono' => $data['telefono'] ?? null]);
        }
        $user->save();

        return back()->with('success', 'Tu perfil se actualizó correctamente.');
    }

    public function updatePassword(Request $request)
    {
        $data = $request->validate([
            'contrasena_actual' => ['required', 'string'],
            'contrasena' => ['required', 'string', 'min:8', 'max:128', 'different:contrasena_actual'],
            'contrasena_confirmation' => ['required', 'same:contrasena'],
        ], ['contrasena_confirmation.same' => 'La confirmación no coincide con la nueva contraseña.']);

        if (! Hash::check($data['contrasena_actual'], $request->user()->password)) {
            return back()->withErrors(['contrasena_actual' => 'La contraseña actual es incorrecta.']);
        }

        $user = $request->user();
        $user->password = $data['contrasena'];
        $user->save();

        return back()->with('success', 'Tu contraseña se actualizó correctamente.');
    }
}
