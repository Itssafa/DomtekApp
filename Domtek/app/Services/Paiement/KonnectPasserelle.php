<?php

namespace App\Services\Paiement;

use App\Models\Facture;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use RuntimeException;

/**
 * Paiement en dinars tunisiens par Konnect (https://konnect.network).
 *
 * Parcours :
 *  1. `POST /payments/init-payment` avec le montant en millimes → `payUrl`
 *     et `paymentRef`, mémorisé sur la facture.
 *  2. Le client paie sur la page Konnect (carte bancaire, e-DINAR, wallet).
 *  3. Konnect renvoie son navigateur vers notre webhook
 *     `GET /api/konnect/retour?payment_ref=…`.
 *  4. On ne croit pas l'appel sur parole : le statut est relu auprès de
 *     Konnect (`GET /payments/{ref}`) avant de marquer la facture payée.
 *
 * Le retour passe par le navigateur du client : il fonctionne donc aussi en
 * local, sans que les serveurs de Konnect aient à joindre `localhost`.
 */
class KonnectPasserelle implements PasserellePaiement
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
        $walletId = config('services.konnect.wallet_id');
        if (!config('services.konnect.api_key') || !$walletId) {
            throw new RuntimeException('Konnect n\'est pas configuré (KONNECT_API_KEY, KONNECT_WALLET_ID).');
        }

        $facture->loadMissing(['organisation', 'client']);
        $client    = $facture->client;
        $typeLabel = self::TYPES[$facture->type] ?? ucfirst($facture->type);
        $ref       = $facture->reference ?? 'N°' . $facture->id;

        $corps = array_filter([
            'receiverWalletId'       => $walletId,
            'token'                  => 'TND',
            // 1 DT = 1 000 millimes.
            'amount'                 => (int) round((float) $facture->montant * 1000),
            'type'                   => 'immediate',
            'description'            => "Facture {$typeLabel} {$ref} — {$facture->organisation->nom}",
            'acceptedPaymentMethods' => ['wallet', 'bank_card', 'e-DINAR'],
            'lifespan'               => (int) config('services.konnect.lifespan', 60),
            'checkoutForm'           => false,
            'addPaymentFeesToAmount' => false,
            'firstName'              => $client?->prenom,
            'lastName'               => $client?->nom,
            'email'                  => $client?->email,
            'phoneNumber'            => $client?->telephone,
            'orderId'                => (string) $facture->id,
            'webhook'                => rtrim(config('app.url'), '/') . '/api/konnect/retour',
            'theme'                  => 'light',
        ], fn ($v) => $v !== null && $v !== '');

        $reponse = $this->http()->post('payments/init-payment', $corps);

        if ($reponse->failed() || !$reponse->json('payUrl')) {
            Log::error('Konnect : échec de création du paiement', [
                'facture_id' => $facture->id,
                'statut'     => $reponse->status(),
                'reponse'    => $reponse->json() ?? $reponse->body(),
            ]);
            throw new RuntimeException('Konnect a refusé la création du paiement.');
        }

        $facture->update(['konnect_payment_ref' => $reponse->json('paymentRef')]);

        return $reponse->json('payUrl');
    }

    /**
     * Relit un paiement chez Konnect. Renvoie l'objet `payment`
     * (`status`, `amount`, `reachedAmount`, `token`…) ou null si la référence
     * est inconnue ou Konnect injoignable.
     */
    public function lirePaiement(string $paymentRef): ?array
    {
        $reponse = $this->http()->get('payments/' . rawurlencode($paymentRef));

        if ($reponse->failed()) {
            Log::warning('Konnect : lecture du paiement impossible', [
                'payment_ref' => $paymentRef,
                'statut'      => $reponse->status(),
            ]);
            return null;
        }

        return $reponse->json('payment');
    }

    /**
     * Le paiement couvre-t-il la facture ? Statut `completed`, en dinars,
     * et montant atteint au moins égal au montant de la facture.
     */
    public function estRegle(array $paiement, Facture $facture): bool
    {
        $attendu = (int) round((float) $facture->montant * 1000);
        $atteint = (int) ($paiement['reachedAmount'] ?? $paiement['amount'] ?? 0);

        return ($paiement['status'] ?? null) === 'completed'
            && strtoupper($paiement['token'] ?? 'TND') === 'TND'
            && $atteint >= $attendu;
    }

    private function http(): PendingRequest
    {
        return Http::baseUrl(rtrim(config('services.konnect.base_url'), '/') . '/')
            ->withHeaders(['x-api-key' => config('services.konnect.api_key')])
            ->acceptJson()
            ->timeout(15);
    }
}
