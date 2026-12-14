<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Providers\RouteServiceProvider;
use Illuminate\Foundation\Auth\AuthenticatesUsers;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class LoginController extends Controller
{
    /*
    |--------------------------------------------------------------------------
    | Login Controller
    |--------------------------------------------------------------------------
    |
    | This controller handles authenticating users for the application and
    | redirecting them to your home screen. The controller uses a trait
    | to conveniently provide its functionality to your applications.
    |
    */

    use AuthenticatesUsers;

    /**
     * Where to redirect users after login.
     *
     * @var string
     */
    protected $redirectTo = RouteServiceProvider::HOME;

    /**
     * Create a new controller instance.
     *
     * @return void
     */
    public function __construct()
    {
        $this->middleware('guest')->except('logout');
    }

    /**
     * Blocca il login agli utenti disabilitati, con un messaggio esplicito.
     */
    protected function attemptLogin(Request $request)
    {
        $user = \App\Models\User::where($this->username(), $request->input($this->username()))->first();

        if ($user && !$user->enabled) {
            throw ValidationException::withMessages([
                $this->username() => ['Utente disabilitato. Contattare l\'amministratore.'],
            ]);
        }

        // attemptLogin arriva dal trait, quindi non c'e' un parent:: da chiamare:
        // si replica il comportamento originale.
        return $this->guard()->attempt(
            $this->credentials($request), $request->boolean('remember')
        );
    }
}
