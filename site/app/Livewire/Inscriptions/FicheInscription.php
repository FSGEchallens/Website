<?php

namespace App\Livewire\Inscriptions;

use App\Models\Inscription;
use App\Services\ListeInscriptions;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\DB;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Visualisation d'une inscription (ouverte par un double-clic dans la liste) : cours et statut, participant,
 * payeur, et les autres inscriptions de la famille (même payeur) que la personne a le droit de voir.
 * L'administrateur peut supprimer l'inscription (ex. inscriptions de test) : le participant et le payeur qui n'ont
 * plus rien sont supprimés avec elle. Tout est inscrit au journal.
 */
#[Title('Inscription')]
class FicheInscription extends Component
{
    #[Locked]
    public int $inscriptionId;

    public function mount(int $inscription, ListeInscriptions $liste): void
    {
        $this->inscriptionId = $liste->requete(auth()->user())->findOrFail($inscription)->id;
    }

    public function supprimer(ListeInscriptions $liste): void
    {
        $this->authorize('supprimer-inscription');

        $inscription = $liste->requete(auth()->user())->findOrFail($this->inscriptionId);
        $nom = $inscription->participant?->nomComplet();

        DB::transaction(function () use ($inscription): void {
            $participant = $inscription->participant;
            $inscription->delete();

            if ($participant && ! $participant->inscriptions()->exists()) {
                $payeur = $participant->payeur;
                $participant->delete();

                if ($payeur && ! $payeur->participants()->exists()) {
                    $payeur->delete();
                }
            }
        });

        session()->flash('confirmation', 'L’inscription de '.$nom.' a été supprimée.');
        $this->redirectRoute('inscriptions.gestion');
    }

    public function render(ListeInscriptions $liste): View
    {
        $inscription = $liste->requete(auth()->user())->with('cours.sessions')->findOrFail($this->inscriptionId);
        $participant = $inscription->participant;
        $payeur = $participant?->payeur;

        $famille = $payeur === null ? collect() : $liste->requete(auth()->user())
            ->whereHas('participant', fn ($q) => $q->where('payeur_id', $payeur->id))
            ->whereKeyNot($inscription->id)
            ->latest('date_inscription')->get();

        return view('livewire.inscriptions.fiche-inscription', [
            'inscription' => $inscription,
            'participant' => $participant,
            'payeur' => $payeur,
            'famille' => $famille,
            'ouiNon' => fn (?bool $valeur) => $valeur === null ? '—' : ($valeur ? 'Oui' : 'Non'),
        ]);
    }
}
