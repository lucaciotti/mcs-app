<x-wire-elements-pro::bootstrap.modal on-submit="save" :content-padding="false">
    <x-slot name="title">
        <h4 class="modal-title">{{ $title }}</h4>
    </x-slot>

    <div class="modal-body">

        <div class="alert alert-warning">
            <span class="fa fa-exclamation-triangle pr-1"></span>
            La password verrà impostata su <strong>{{ $affected }}</strong> utenti con ruolo <strong>User</strong>.
            Gli utenti già disabilitati resteranno disabilitati.
        </div>

        <div class="form-group">
            <label for="password">Nuova password</label>
            <input id="password" type="password" autocomplete="new-password"
                class="form-control @error('password') is-invalid @enderror"
                wire:model.lazy="password">
            @error('password') <span class="text-danger">{{ $message }}</span> @enderror
            <small class="form-text text-muted">Minimo 8 caratteri.</small>
        </div>

        <div class="form-group">
            <label for="password_confirmation">Ripeti password</label>
            <input id="password_confirmation" type="password" autocomplete="new-password"
                class="form-control" wire:model.lazy="password_confirmation">
        </div>

    </div>

    <x-slot name="buttons">
        <button type="button" class="btn btn-default float-left" wire:click="$emit('modal.close')">Cancella</button>
        <button type="submit" class="btn btn-primary">Imposta password</button>
    </x-slot>
</x-wire-elements-pro::bootstrap.modal>
