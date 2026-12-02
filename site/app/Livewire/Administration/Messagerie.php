<?php

namespace App\Livewire\Administration;

use App\Enums\Role;
use App\Models\Fonction;
use App\Models\TacheMessagerie;
use App\Models\User;
use App\Services\TachesMessagerie;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Administration → E-mails (administrateur) : les boîtes e-mail et listes de distribution de la société, qui se
 * gèrent à la main dans l'espace client VTX.
 *
 * - Tâches à faire chez VTX (créées automatiquement quand le site change) : en rouge, « En attente de validation
 *   du Webmaster », jusqu'à ce qu'il clique sur « Fait ».
 * - Liste des membres (e-mail société et privé = déviation), du comité et des commissions avec leurs personnes ;
 *   ce qui a une tâche en attente est en rouge.
 */
#[Title('E-mails')]
class Messagerie extends Component
{
    public bool $afficherFaites = false;

    public ?string $confirmation = null;

    public function mount(): void
    {
        $this->authorize('consulter-journal');
    }

    public function valider(int $id): void
    {
        $this->authorize('consulter-journal');
        $tache = TacheMessagerie::enAttente()->findOrFail($id);
        $tache->update(['statut' => 'fait', 'fait_le' => now(), 'fait_par' => auth()->id()]);
        $this->confirmation = 'Tâche faite : '.$tache->description().'.';
    }

    public function render(): View
    {
        $enAttente = TacheMessagerie::enAttente()->with('membre')->orderByRaw('a_faire_des is null desc')->orderBy('a_faire_des')->orderBy('id')->get();

        return view('livewire.administration.messagerie', [
            'enAttente' => $enAttente,
            'faites' => $this->afficherFaites
                ? TacheMessagerie::whereIn('statut', ['fait', 'annulee'])->with(['membre', 'auteurValidation'])->latest('updated_at')->limit(100)->get()
                : collect(),
            'membres' => User::orderByRaw('date_sortie is not null')->orderBy('nom')->orderBy('prenom')->get(),
            'comite' => Fonction::duComite()->with('membres')->get(),
            'commissions' => Fonction::commissions()->with('membres')->get(),
            'listesRoles' => collect(TachesMessagerie::listesParRole())->map(fn (string $role, string $adresse) => [
                'adresse' => $adresse,
                'role' => Role::from($role),
                'membres' => TachesMessagerie::membresDuRole($role),
            ])->values(),
            // Ce qui attend une action chez VTX : par membre, et par liste (adresse) => personnes ajoutées / retirées.
            'membresEnAttente' => $enAttente->pluck('user_id')->filter()->unique()->all(),
            'listesEnAttente' => $this->listesEnAttente($enAttente),
            'domaine' => config('app.domaine_email'),
            'estSociete' => fn (?string $email) => TachesMessagerie::estSociete($email),
        ]);
    }

    /**
     * @param  Collection<int, TacheMessagerie>  $taches
     * @return array<string, array{ajouts: array<int, int>, retraits: Collection<int, TacheMessagerie>, liste: bool}>
     */
    private function listesEnAttente(Collection $taches): array
    {
        $listes = [];

        foreach ($taches->whereIn('type', ['ajouter_liste', 'retirer_liste', 'creer_liste']) as $tache) {
            $cle = mb_strtolower((string) $tache->adresse);
            $listes[$cle] ??= ['ajouts' => [], 'retraits' => collect(), 'liste' => false];

            match ($tache->type) {
                'ajouter_liste' => $listes[$cle]['ajouts'][] = (int) $tache->user_id,
                'retirer_liste' => $listes[$cle]['retraits']->push($tache),
                default => $listes[$cle]['liste'] = true,
            };
        }

        return $listes;
    }
}
