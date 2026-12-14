{{-- Messaggi flash globali (es. licenza esportazioni non abilitata) --}}
@if (session('error'))
    <div class="alert alert-danger alert-dismissible fade show" role="alert">
        <span class="fa fa-ban pr-2"></span>{{ session('error') }}
        <button type="button" class="close" data-dismiss="alert" aria-label="Chiudi">
            <span aria-hidden="true">&times;</span>
        </button>
    </div>
@endif

@if (session('success'))
    <div class="alert alert-success alert-dismissible fade show" role="alert">
        <span class="fa fa-check pr-2"></span>{{ session('success') }}
        <button type="button" class="close" data-dismiss="alert" aria-label="Chiudi">
            <span aria-hidden="true">&times;</span>
        </button>
    </div>
@endif
