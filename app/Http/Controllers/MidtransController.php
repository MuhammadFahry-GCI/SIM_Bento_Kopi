<?php

namespace App\Http\Controllers;

use App\Services\MidtransService;
use Illuminate\Http\Request;

class MidtransController extends Controller
{
    public function notifikasi(Request $request)
    {
        $d = $request->all();

        // Verifikasi tanda tangan, supaya orang lain tidak bisa memalsukan "lunas"
        $signature = hash(
            'sha512',
            ($d['order_id'] ?? '') . ($d['status_code'] ?? '') . ($d['gross_amount'] ?? '')
                . config('services.midtrans.server_key')
        );

        if (!hash_equals($signature, $d['signature_key'] ?? '')) {
            abort(403, 'Signature tidak valid');
        }

        MidtransService::terapkan(
            $d['order_id'],
            $d['transaction_status'],
            $d['fraud_status'] ?? null,
            $d['gross_amount'] ?? null
        );

        return response()->json(['ok' => true]);
    }
}
