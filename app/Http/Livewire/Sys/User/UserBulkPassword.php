<?php

namespace App\Http\Livewire\Sys\User;

use App\Models\User;
use Auth;
use Hash;
use Log;
use WireElements\Pro\Components\Modal\Modal;

/**
 * Assegna la stessa password a tutti gli utenti con ruolo "user".
 */
class UserBulkPassword extends Modal
{
    public $title = 'Password unica per utenti "User"';

    public $password;
    public $password_confirmation;

    /** Quanti utenti verranno toccati (mostrato nel modal). */
    public $affected = 0;

    protected function rules()
    {
        return [
            'password' => 'required|string|min:8|confirmed',
        ];
    }

    protected $messages = [
        'password.required' => 'Password obbligatoria!',
        'password.min' => 'La password deve contenere almeno 8 caratteri',
        'password.confirmed' => 'Le due password non coincidono',
    ];

    public function mount()
    {
        $this->affected = $this->targets()->count();
    }

    public function updated($propertyName)
    {
        $this->validateOnly($propertyName);
    }

    /**
     * Utenti con ruolo "user".
     */
    private function targets()
    {
        return User::whereHas('roles', fn ($q) => $q->where('name', 'user'));
    }

    public function save()
    {
        if (!Auth::check() || !Auth::user()->hasRole('admin')) {
            abort(403);
        }

        $this->validate();

        $count = $this->targets()->update([
            'password' => Hash::make($this->password),
        ]);

        Log::info('Password impostata per ' . $count . ' utenti con ruolo user da ' . Auth::user()->name);

        $this->close(
            andEmit: [
                'refreshDatatable'
            ]
        );
    }

    public function render()
    {
        return view('livewire.sys.user.user-bulk-password');
    }

    public static function behavior(): array
    {
        return [
            'close-on-escape' => true,
            'close-on-backdrop-click' => false,
            'trap-focus' => true,
            'remove-state-on-close' => true,
        ];
    }
}
