<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\Customer;
use App\Models\User;
use Illuminate\Auth\Events\Registered;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\Rules;
use Inertia\Inertia;
use Inertia\Response;

class RegisteredUserController extends Controller
{
    /**
     * Show the registration page.
     */
    public function create(): Response
    {
        return Inertia::render('auth/register');
    }

    /**
     * Handle an incoming registration request.
     *
     * @throws \Illuminate\Validation\ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'name' => 'required|string|max:255',
            'email' => 'required|string|lowercase|email|max:255|unique:'.User::class,
            'password' => ['required', 'confirmed', Rules\Password::defaults()],
        ]);

        $user = User::create([
            'name' => $request->name,
            'email' => $request->email,
            'password' => Hash::make($request->password),
        ]);
        $user->assignRole('cliente');

        // Vincula la cuenta con su cliente (por email), sin duplicarlo si ya existía.
        Customer::firstOrCreate(
            ['email' => $request->email],
            [
                'business_name' => $request->name,
                'tax_status' => 'Consumidor Final',
            ]
        );

        // Envía el email de confirmación. Si el correo falla, la cuenta ya existe y puede pedirlo de nuevo.
        rescue(fn () => event(new Registered($user)));

        Auth::login($user);

        return redirect()->intended(route('dashboard', absolute: false));
    }
}
