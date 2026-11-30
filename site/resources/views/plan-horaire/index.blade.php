{{-- Plan horaire de la semaine (occupation des salles), généré depuis la gestion des groupes. --}}
@extends('layouts.app')

@section('titre', 'Plan horaire')

@section('contenu')
    <div class="barre">
        <h1>Plan horaire</h1>
        <div class="actions">
            <a class="bouton bouton--secondaire" href="{{ route('plan-horaire', ['format' => 'docx']) }}">Word (.docx)</a>
            <a class="bouton" href="{{ route('plan-horaire', ['impression' => 1]) }}" target="_blank">Imprimer / PDF</a>
        </div>
    </div>
    <p class="discret">
        Occupation des salles par les cours actifs des groupes affichés sur le site. Le plan se met à jour tout seul
        quand un cours, une session, une salle ou un moniteur change dans « Groupes ».
    </p>

    <div class="tableau-conteneur">
        @include('plan-horaire._tableau')
    </div>
@endsection
