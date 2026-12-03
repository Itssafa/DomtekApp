<?php

namespace App\Services\Paiement;

use App\Models\Facture;
use Stripe\Checkout\Session as StripeSession;
use Stripe\Stripe;

/**
 * Paiement par Stripe Checkout.
 *
 * Le compte Stripe n'accepte pas le dinar : le montant de la facture (en DT)
 * est converti au taux STRIPE_TAUX_TND. Passerelle de secours depuis A50 ;
 * Konnect encaisse directement en dinars.
 */
class StripePasserelle implements PasserellePaiement
{
    private const TYPES = [
        'eau'             => 'Eau',
        'electricite'     => 'Électricité',
        'gaz'             => 'Gaz',
        'electricite_gaz' => 'Électricité & Gaz',
        'loyer'           => 'Loyer',
    ];

    public function creerLienPaiement(Facture $facture): string
    {
        Stripe::setApiKey(config('services.stripe.secret'));

        $frontendUrl = config('services.frontend.url');
        $typeLabel   = self::TYPES[$facture->type] ?? ucfirst($facture->type);
        $ref         = $facture->reference ?? 'N°' . $facture->id;
        $currency    = strtolower(config('services.stripe.currency', 'eur'));
        $montantDt   = (float) $facture->montant;
        $affichage   = number_format($montantDt, 3, ',', ' ') . ' DT';

        // Sans conversion, une facture de 300 DT était encaissée 300 €.
        if ($currency === 'tnd') {
            $montant     = $montantDt;
            $description = $facture->organisation->nom;
        } else {
            $taux        = (float) config('services.stripe.taux_tnd', 3.4);
            $montant     = $montantDt / $taux;
            $description = $facture->organisation->nom . " — Montant de la facture : {$affichage}, réglé en "
                . strtoupper($currency) . ' au taux de 1 ' . strtoupper($currency) . ' = '
                . number_format($taux, 3, ',', ' ') . ' DT';
        }

        $session = StripeSession::create([
            'payment_method_types' => ['card'],
            'line_items'           => [[
                'price_data' => [
                    'currency'     => $currency,
                    'product_data' => [
                        'name'        => "Facture {$typeLabel} — {$ref} — {$affichage}",
                        'description' => $description,
                    ],
                    'unit_amount' => self::uniteMinimale($montant, $currency),
                ],
                'quantity' => 1,
            ]],
            'mode'        => 'payment',
            'success_url' => $frontendUrl . '/paiement/succes?ref={CHECKOUT_SESSION_ID}',
            'cancel_url'  => $frontendUrl . '/paiement/annule',
            'metadata'    => [
                'payment_token' => $facture->payment_token,
                'facture_id'    => $facture->id,
            ],
        ]);

        $facture->update(['stripe_session_id' => $session->id]);

        return $session->url;
    }

    /**
     * Montant dans la plus petite unité de la devise. Les devises à trois
     * décimales (TND…) doivent être un multiple de 10 chez Stripe.
     */
    private static function uniteMinimale(float $montant, string $currency): int
    {
        if (in_array($currency, ['tnd', 'bhd', 'jod', 'kwd', 'omr'], true)) {
            return (int) (round($montant * 100) * 10);
        }

        return (int) round($montant * 100);
    }
}
