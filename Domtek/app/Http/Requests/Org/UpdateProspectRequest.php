<?php

namespace App\Http\Requests\Org;

use App\Rules\NumeroPieceIdentite;
use App\Rules\TelephoneTunisien;
use Illuminate\Foundation\Http\FormRequest;

class UpdateProspectRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'civilite'          => ['nullable', 'in:M.,Mme,Mlle'],
            'nom'               => ['sometimes', 'string', 'max:100'],
            'prenom'            => ['sometimes', 'string', 'max:100'],
            // Cf. StoreProspectRequest : obligatoire comme pour un client (A49).
            'email'             => ['sometimes', 'required', 'email', 'max:255'],
            'telephone'         => ['sometimes', 'required', 'string', 'max:20', new TelephoneTunisien],
            'adresse'           => ['nullable', 'string', 'max:255'],
            'ville'             => ['nullable', 'string', 'max:100'],
            'date_naissance'    => ['nullable', 'date', 'before:today', 'after:1900-01-01'],
            'lieu_naissance'    => ['nullable', 'string', 'max:100'],
            'type_piece'        => ['nullable', 'in:CIN,Passeport'],
            'cin'               => ['sometimes', 'required', 'string', 'max:20', new NumeroPieceIdentite],
            'cin_delivree_le'   => ['sometimes', 'required', 'date', 'before_or_equal:today'],
            'cin_delivree_a'    => ['sometimes', 'required', 'string', 'max:100'],
            'urgence_nom'       => ['nullable', 'string', 'max:100'],
            'urgence_telephone' => ['nullable', 'string', 'max:20', new TelephoneTunisien],
            'urgence_relation'  => ['nullable', 'string', 'max:50'],
            'notes'              => ['nullable', 'string'],
            'source_connaissance'        => ['nullable', 'in:facebook,instagram,amis_famille,publicite,site_web,google,agence_partenaire,autre'],
            'source_connaissance_detail' => ['nullable', 'string', 'max:150'],
            // Profil prospect
            'profession'         => ['nullable', 'string', 'max:150'],
            'revenus_mensuels'   => ['nullable', 'in:moins_1000,1000_2000,3000_6000,7000_10000,plus_10000'],
            'composition_foyer'  => ['nullable', 'array'],
            'composition_foyer.*'=> ['in:enfants,animaux'],
            'biens_interet'      => ['nullable', 'array'],
            'biens_interet.*'    => ['integer', 'exists:biens,id'],
            'score_solvabilite'          => ['nullable', 'in:verifie,plutot_verifie,plutot_non_verifie,non_verifie'],
            'impression_premiere_visite' => ['nullable', 'in:très_satisfait,satisfait,neutre,plutot_non_satisfait,non_satisfait'],
            'hierarchie_besoins' => ['nullable', 'array'],
            'hierarchie_besoins.*' => ['in:prix,emplacement,superficie,transport,commodites'],
        ];
    }
}
