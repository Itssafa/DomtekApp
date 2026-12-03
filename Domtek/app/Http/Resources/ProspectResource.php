<?php

namespace App\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProspectResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id'                 => $this->id,
            'client_id'          => $this->client_id,
            'converti'           => $this->client_id !== null,
            'civilite'           => $this->civilite,
            'nom'                => $this->nom,
            'prenom'             => $this->prenom,
            'nom_complet'        => trim(($this->civilite ? $this->civilite . ' ' : '') . $this->prenom . ' ' . $this->nom),
            'email'              => $this->email,
            'telephone'          => $this->telephone,
            'adresse'            => $this->adresse,
            'ville'              => $this->ville,
            'date_naissance'     => $this->date_naissance?->format('Y-m-d'),
            'lieu_naissance'     => $this->lieu_naissance,
            'type_piece'         => $this->type_piece,
            'cin'                => $this->cin,
            'cin_delivree_le'    => $this->cin_delivree_le?->format('Y-m-d'),
            'cin_delivree_a'     => $this->cin_delivree_a,
            'document_url'       => $this->document_identite
                                     ? asset('storage/' . $this->document_identite)
                                     : null,
            'urgence_nom'        => $this->urgence_nom,
            'urgence_telephone'  => $this->urgence_telephone,
            'urgence_relation'   => $this->urgence_relation,
            'notes'                      => $this->notes,
            'source_connaissance'        => $this->source_connaissance,
            'source_connaissance_detail' => $this->source_connaissance_detail,
            // Profil prospect
            'profession'         => $this->profession,
            'revenus_mensuels'   => $this->revenus_mensuels,
            'composition_foyer'  => $this->composition_foyer ?? [],
            'biens_interet'      => $this->biens_interet ?? [],
            'score_solvabilite'          => $this->score_solvabilite,
            'impression_premiere_visite' => $this->impression_premiere_visite,
            'hierarchie_besoins'         => $this->hierarchie_besoins ?? [],
            // Score calculé
            'score_opportunite'  => $this->scoreOpportunite(),
            // Relations
            'created_at'         => $this->created_at->format('Y-m-d H:i:s'),
            'updated_at'         => $this->updated_at->format('Y-m-d H:i:s'),
        ];
    }
}
