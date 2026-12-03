<?php

namespace App\Services\Paiement;

use App\Models\Facture;

/**
 * Passerelle de paiement en ligne des factures.
 *
 * La passerelle active est choisie par `PAIEMENT_PASSERELLE` (konnect ou
 * stripe). Le lien envoyé au client (`/api/pay/{token}`) reste le même quelle
 * que soit la passerelle : seule la page vers laquelle il redirige change.
 */
interface PasserellePaiement
{
    /**
     * Crée le paiement chez le prestataire et renvoie l'URL de sa page de
     * paiement, vers laquelle le client est redirigé.
     */
    public function creerLienPaiement(Facture $facture): string;
}
