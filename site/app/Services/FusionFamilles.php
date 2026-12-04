<?php

namespace App\Services;

use App\Models\Participant;
use App\Models\Payeur;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;

/**
 * Fusion des doublons de familles : deux représentants légaux avec le même e-mail, le même prénom et le même nom
 * (sans tenir compte des majuscules ni des espaces) sont la même personne. Ex. une faute de frappe dans l'e-mail,
 * corrigée ensuite.
 *
 * La fiche gardée reçoit les gymnastes de l'autre ; les champs vides de la fiche gardée sont complétés.
 * Deux gymnastes identiques (prénom, nom, date de naissance) dans la même famille sont aussi fusionnés : les
 * inscriptions passent sur la fiche gardée. Les fiches vides sont ensuite supprimées. Tout est inscrit au journal.
 */
class FusionFamilles
{
    /**
     * Autres représentants légaux identiques à celui-ci (même e-mail, prénom et nom).
     *
     * @return Collection<int, Payeur>
     */
    public function doublonsDe(Payeur $payeur): Collection
    {
        if (blank($payeur->email)) {
            return collect();
        }

        return Payeur::whereKeyNot($payeur->id)
            ->whereRaw('LOWER(TRIM(email)) = ?', [self::cle($payeur->email)])
            ->whereRaw('LOWER(TRIM(prenom)) = ?', [self::cle($payeur->prenom)])
            ->whereRaw('LOWER(TRIM(nom)) = ?', [self::cle($payeur->nom)])
            ->orderBy('id')->get();
    }

    /**
     * Fusionne $doublon dans $garde (puis supprime $doublon).
     */
    public function fusionnerPayeurs(Payeur $garde, Payeur $doublon): void
    {
        if ($garde->is($doublon)) {
            return;
        }

        DB::transaction(function () use ($garde, $doublon): void {
            $this->completer($garde, $doublon, ['mobile', 'rue', 'numero', 'npa', 'localite', 'pays', 'date_naissance']);

            foreach ($doublon->participants()->get() as $participant) {
                $participant->update(['payeur_id' => $garde->id]);
            }

            $this->fusionnerGymnastes($garde);
            $doublon->delete();
        });
    }

    /**
     * Fusionne les gymnastes identiques d'une même famille (prénom, nom, date de naissance).
     *
     * @return int nombre de gymnastes fusionnés
     */
    public function fusionnerGymnastes(Payeur $payeur): int
    {
        $fusionnes = 0;
        $groupes = $payeur->participants()->orderBy('id')->get()->groupBy(fn (Participant $p) => self::cle($p->prenom).'|'.self::cle($p->nom).'|'.$p->date_naissance?->toDateString());

        foreach ($groupes as $identiques) {
            $garde = $identiques->shift();

            foreach ($identiques as $doublon) {
                $this->fusionnerParticipants($garde, $doublon);
                $fusionnes++;
            }
        }

        return $fusionnes;
    }

    public function fusionnerParticipants(Participant $garde, Participant $doublon): void
    {
        DB::transaction(function () use ($garde, $doublon): void {
            $this->completer($garde, $doublon, ['avs', 'no_fsg', 'sexe', 'nationalite', 'langue_maternelle', 'mobile', 'email',
                'droit_image', 'autorisation_soins', 'etudiant', 'carte_etudiant']);

            foreach ($doublon->inscriptions()->get() as $inscription) {
                $inscription->update(['participant_id' => $garde->id]);
            }

            // Carte gardée sur l'autre fiche : celle du doublon est archivée puis effacée.
            if ($doublon->carte_etudiant && $doublon->carte_etudiant !== $garde->carte_etudiant
                && Storage::disk(Participant::DISQUE_CARTES)->exists($doublon->carte_etudiant)) {
                $doublon->archiverFichier('carte_etudiant', Participant::DISQUE_CARTES, $doublon->carte_etudiant);
                Storage::disk(Participant::DISQUE_CARTES)->delete($doublon->carte_etudiant);
            }

            $doublon->delete();
        });
    }

    /**
     * Fusionne tous les doublons existants. La fiche gardée est la plus récemment modifiée.
     *
     * @return array{familles: int, gymnastes: int}
     */
    public function toutFusionner(): array
    {
        $familles = 0;
        $gymnastes = 0;
        $groupes = Payeur::whereNotNull('email')->where('email', '!=', '')->get()
            ->groupBy(fn (Payeur $p) => self::cle($p->email).'|'.self::cle($p->prenom).'|'.self::cle($p->nom));

        foreach ($groupes as $identiques) {
            $identiques = $identiques->sortByDesc(fn (Payeur $p) => [$p->updated_at?->timestamp ?? 0, $p->id])->values();
            $garde = $identiques->shift();

            foreach ($identiques as $doublon) {
                $avant = $garde->participants()->count() + $doublon->participants()->count();
                $this->fusionnerPayeurs($garde, $doublon);
                $gymnastes += $avant - $garde->participants()->count();
                $familles++;
            }
        }

        // Gymnastes en double dans une même famille (sans doublon de représentant).
        foreach (Payeur::has('participants', '>', 1)->get() as $payeur) {
            $gymnastes += $this->fusionnerGymnastes($payeur);
        }

        return ['familles' => $familles, 'gymnastes' => $gymnastes];
    }

    /**
     * Complète les champs vides de $garde avec ceux de $doublon.
     *
     * @param  array<int, string>  $champs
     */
    private function completer(Payeur|Participant $garde, Payeur|Participant $doublon, array $champs): void
    {
        foreach ($champs as $champ) {
            if (blank($garde->getAttribute($champ)) && filled($doublon->getAttribute($champ))) {
                $garde->setAttribute($champ, $doublon->getAttribute($champ));
            }
        }

        $garde->save();
    }

    private static function cle(?string $texte): string
    {
        return mb_strtolower(trim((string) $texte));
    }
}
