@extends('layouts.dashboard', ['active' => ''])

@section('title', 'Confirmer votre mot de passe')

@section('content')
    <x-page-heading title="Confirmez votre mot de passe" eyebrow="Zone sensible"
        description="Vous accédez à la gestion des comptes ou des droits. Par sécurité, saisissez à nouveau votre mot de passe. Cette confirmation reste valable 15 minutes." />

    <section class="card" style="max-width: 520px;">
        <form method="POST" action="{{ route('mot-de-passe.confirmer') }}">
            @csrf
            <div class="form-group">
                <label class="form-label" for="confirmPassword">Mot de passe</label>
                <input type="password" id="confirmPassword" name="password" class="form-input" autocomplete="current-password" required autofocus
                    @error('password') aria-invalid="true" aria-describedby="confirmPasswordError" @enderror>
                @error('password')<p id="confirmPasswordError" class="field-error">{{ $message }}</p>@enderror
            </div>
            <div class="btn-group" style="margin-top: 18px;">
                <button type="submit" class="btn primary">Confirmer</button>
                <a href="{{ route(home_route_name(auth()->user())) }}" class="btn">Annuler</a>
            </div>
        </form>
    </section>
@endsection
