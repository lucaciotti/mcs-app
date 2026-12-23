<x-wire-elements-pro::bootstrap.modal on-submit="save" :content-padding="false">
    <x-slot name="title">
        <h4 class="modal-title">{{ $title }}</h4>
    </x-slot>

    <div class="modal-body">
        <div class="alert alert-info">
            <span class="fa fa-info-circle pr-1"></span>
            Il file deve contenere in colonna <strong>A</strong> il <strong>cod. articolo</strong>
            (colonna <strong>B</strong>: descrizione, facoltativa).
            <br>
            I prodotti presenti nel file verranno <strong>esclusi dalla valorizzazione inventario</strong>
            e resteranno inventariabili anche se disabilitati. Tutti gli altri prodotti torneranno inclusi.
        </div>

        <div class="form-group">
            <label for="file">Carica Excel</label>
            <input id="file" type="file" class="btn btn-default w-100" wire:model.lazy="file">
            @error('file') <span class="text-danger">{{ $message }}</span> @enderror
            @error('file_extension') <span class="text-danger">{{ $message }}</span> @enderror
        </div>
        <div wire:loading wire:target="file">Uploading...</div>

        <x-adminlte-input name="filename" label="Nome File" placeholder="Nome File" error-key="filename"
            wire:model.lazy="filename" disabled />
    </div>

    <x-slot name="buttons">
        <button type="button" class="btn btn-default float-left" wire:click="$emit('modal.close')">Cancella</button>
        <button type="submit" class="btn btn-primary">Salva</button>
    </x-slot>
</x-wire-elements-pro::bootstrap.modal>
