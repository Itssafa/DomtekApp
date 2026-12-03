<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Paiement en dinars par Konnect (A50) : la référence du paiement Konnect
 * permet de retrouver la facture quand Konnect renvoie le client vers
 * `/api/konnect/retour?payment_ref=…`.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('factures', function (Blueprint $table) {
            $table->string('konnect_payment_ref', 64)->nullable()->unique()->after('stripe_session_id');
        });
    }

    public function down(): void
    {
        Schema::table('factures', function (Blueprint $table) {
            $table->dropUnique(['konnect_payment_ref']);
            $table->dropColumn('konnect_payment_ref');
        });
    }
};
