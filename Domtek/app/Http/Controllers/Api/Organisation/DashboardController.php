<?php

namespace App\Http\Controllers\Api\Organisation;

use App\Http\Controllers\Controller;
use App\Models\Annonce;
use App\Models\Bien;
use App\Models\Contrat;
use App\Models\Employe;
use App\Models\Facture;
use App\Models\Location;
use App\Models\Prospect;
use App\Models\Tache;
use App\Models\Visite;
use Illuminate\Http\JsonResponse;

/**
 * Résumé de l'écran d'accueil (A51) : quelques chiffres et, surtout, ce qui
 * demande une action — visites des 7 prochains jours, tâches ouvertes, baux
 * qui se terminent, factures en retard.
 *
 * Une seule requête au lieu de six : l'ancien écran appelait des listes que
 * l'employé n'a pas le droit de lire (factures, employés), et un seul refus
 * faisait tomber tous les chiffres.
 */
class DashboardController extends Controller
{
    public function __invoke(): JsonResponse
    {
        $user    = auth()->user();
        $employe = $user->isEmploye() ? $user->employe : null;
        $orgId   = $employe ? $employe->organisation_id : $user->organisation->id;
        $today   = now()->startOfDay();

        $compteurs = [
            'biens'             => Bien::where('organisation_id', $orgId)->count(),
            'biens_disponibles' => Bien::where('organisation_id', $orgId)->where('statut', 'disponible')->count(),
            'annonces_publiees' => Annonce::where('organisation_id', $orgId)->where('statut', 'publiee')->count(),
            'locations_actives' => Location::where('organisation_id', $orgId)->where('statut', 'actif')->count(),
            'contrats_actifs'   => Contrat::where('organisation_id', $orgId)->where('statut', 'actif')->count(),
            'prospects'         => Prospect::where('organisation_id', $orgId)->count(),
        ];

        // Visites planifiées des 7 prochains jours ; l'employé ne voit que les siennes.
        $visites = Visite::with(['prospect:id,nom,prenom', 'bien:id,designation', 'employe:id,nom,prenom'])
            ->where('organisation_id', $orgId)
            ->where('statut', 'planifiee')
            ->whereBetween('date_visite', [$today, $today->copy()->addDays(7)->endOfDay()])
            ->when($employe, fn ($q) => $q->where('employe_id', $employe->id))
            ->orderBy('date_visite')
            ->limit(8)
            ->get()
            ->map(fn (Visite $v) => [
                'id'       => $v->id,
                'date'     => $v->date_visite?->toIso8601String(),
                'prospect' => $v->prospect ? trim($v->prospect->prenom . ' ' . $v->prospect->nom) : null,
                'bien'     => $v->bien?->designation,
                'agent'    => $v->employe ? trim($v->employe->prenom . ' ' . $v->employe->nom) : $v->nom_agent,
            ]);

        // Tâches ouvertes, même portée que la liste des tâches.
        $taches = Tache::where('organisation_id', $orgId)
            ->when($employe, fn ($q) => $q->where('created_by', $user->id))
            ->whereIn('statut', ['a_faire', 'en_cours'])
            ->orderByRaw("FIELD(priorite, 'haute', 'normale', 'basse')")
            ->orderByRaw('date_echeance IS NULL, date_echeance')
            ->limit(6)
            ->get(['id', 'titre', 'date_echeance', 'priorite', 'statut'])
            ->map(fn (Tache $t) => [
                'id'            => $t->id,
                'titre'         => $t->titre,
                'date_echeance' => $t->date_echeance?->toDateString(),
                'priorite'      => $t->priorite,
                'statut'        => $t->statut,
            ]);

        // Baux actifs qui se terminent dans les 60 jours.
        $baux = Location::with(['client', 'prospect'])
            ->where('organisation_id', $orgId)
            ->where('statut', 'actif')
            ->whereBetween('date_fin', [$today, $today->copy()->addDays(60)])
            ->orderBy('date_fin')
            ->limit(6)
            ->get()
            ->map(fn (Location $l) => [
                'id'          => $l->id,
                'designation' => $l->designation,
                'locataire'   => $l->locataire_nom_display,
                'date_fin'    => $l->date_fin?->toDateString(),
            ]);

        $reponse = compact('compteurs', 'visites', 'taches', 'baux');

        // Factures et effectif : réservés au gérant de l'agence.
        if (! $employe) {
            $impayees = Facture::where('organisation_id', $orgId)->where('statut', '!=', 'payee');

            $reponse['compteurs']['employes']          = Employe::where('organisation_id', $orgId)->count();
            $reponse['compteurs']['factures_impayees'] = (clone $impayees)->count();
            $reponse['compteurs']['montant_impaye']    = (float) (clone $impayees)->sum('montant');

            $reponse['factures_en_retard'] = (clone $impayees)
                ->with('client:id,nom,prenom')
                ->where(fn ($q) => $q->where('statut', 'en_retard')->orWhere('date_echeance', '<', $today))
                ->orderBy('date_echeance')
                ->limit(6)
                ->get()
                ->map(fn (Facture $f) => [
                    'id'            => $f->id,
                    'reference'     => $f->reference,
                    'type'          => $f->type,
                    'client'        => $f->client ? trim($f->client->prenom . ' ' . $f->client->nom) : null,
                    'montant'       => (float) $f->montant,
                    'date_echeance' => $f->date_echeance?->toDateString(),
                ]);
        }

        return response()->json($reponse);
    }
}
