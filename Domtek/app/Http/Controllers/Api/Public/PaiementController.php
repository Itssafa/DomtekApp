<?php

namespace App\Http\Controllers\Api\Public;

use App\Http\Controllers\Controller;
use App\Models\Facture;
use App\Services\Paiement\KonnectPasserelle;
use App\Services\Paiement\PasserellePaiement;
use App\Services\Paiement\StripePasserelle;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Stripe\Exception\SignatureVerificationException;
use Stripe\Webhook;
use Throwable;

class PaiementController extends Controller
{
    /**
     * Redirige le client vers la page de paiement de la passerelle active
     * (PAIEMENT_PASSERELLE : konnect en dinars, ou stripe).
     * URL publique, accessible depuis le lien de l'e-mail et l'espace client.
     */
    public function payer(string $token): RedirectResponse
    {
        $facture = Facture::where('payment_token', $token)
            ->with('organisation')
            ->firstOrFail();

        $frontendUrl = config('services.frontend.url');

        if ($facture->statut === Facture::STATUT_PAYEE) {
            return redirect($frontendUrl . '/paiement/deja-paye');
        }

        try {
            return redirect($this->passerelle()->creerLienPaiement($facture));
        } catch (Throwable $e) {
            Log::error('Paiement : création du lien impossible', [
                'facture_id' => $facture->id,
                'passerelle' => config('services.paiement.passerelle'),
                'erreur'     => $e->getMessage(),
            ]);

            return redirect($frontendUrl . '/paiement/annule?erreur=1');
        }
    }

    /**
     * Retour de Konnect après un paiement : `GET /api/konnect/retour?payment_ref=…`.
     *
     * Le navigateur du client y est renvoyé par Konnect. Le statut est relu
     * chez Konnect avant de marquer la facture payée : un appel forgé avec une
     * référence quelconque ne suffit donc pas. Un second appel pour un paiement
     * déjà enregistré ne change rien.
     */
    public function konnectRetour(Request $request, KonnectPasserelle $konnect): RedirectResponse
    {
        $frontendUrl = config('services.frontend.url');
        $ref         = (string) $request->query('payment_ref', '');

        $facture = $ref !== ''
            ? Facture::where('konnect_payment_ref', $ref)->first()
            : null;

        if (!$facture) {
            return redirect($frontendUrl . '/paiement/annule');
        }

        if ($facture->statut === Facture::STATUT_PAYEE) {
            return redirect($frontendUrl . '/paiement/succes?ref=' . urlencode($ref));
        }

        $paiement = $konnect->lirePaiement($ref);

        if ($paiement && $konnect->estRegle($paiement, $facture)) {
            $facture->update(['statut' => Facture::STATUT_PAYEE]);

            return redirect($frontendUrl . '/paiement/succes?ref=' . urlencode($ref));
        }

        return redirect($frontendUrl . '/paiement/annule');
    }

    /**
     * Webhook Stripe : marque la facture comme payée après confirmation du paiement.
     */
    public function webhook(Request $request): JsonResponse
    {
        $payload   = $request->getContent();
        $signature = $request->header('Stripe-Signature');
        $secret    = config('services.stripe.webhook_secret');

        try {
            $event = Webhook::constructEvent($payload, $signature, $secret);
        } catch (SignatureVerificationException $e) {
            return response()->json(['error' => 'Signature invalide.'], 400);
        }

        if ($event->type === 'checkout.session.completed') {
            /** @var \Stripe\Checkout\Session $session */
            $session = $event->data->object;
            $token   = $session->metadata->payment_token ?? null;

            if ($token) {
                Facture::where('payment_token', $token)
                    ->where('statut', '!=', Facture::STATUT_PAYEE)
                    ->update(['statut' => Facture::STATUT_PAYEE]);
            }
        }

        return response()->json(['status' => 'ok']);
    }

    private function passerelle(): PasserellePaiement
    {
        return config('services.paiement.passerelle') === 'stripe'
            ? app(StripePasserelle::class)
            : app(KonnectPasserelle::class);
    }
}
