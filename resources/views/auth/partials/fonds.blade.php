{{-- Photos de toutes les disciplines, en fondu (dossier public/img/fond) ; défilement : js/auth-fonds.js. --}}
<div class="auth-fonds" aria-hidden="true">
    @foreach (images_de_fond() as $image)
        <div @class(['auth-fond', 'is-active' => $loop->first]) style="--fond: url('{{ $image }}');"></div>
    @endforeach
</div>
