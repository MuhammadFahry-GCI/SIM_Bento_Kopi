<?php

namespace App\Http\Controllers;

use App\Exceptions\MidtransPaymentException;
use App\Models\Pesanan;
use App\Services\MidtransPaymentService;
use Illuminate\Http\Request;

class MidtransNotificationController extends Controller
{
    public function notify(Request $request, MidtransPaymentService $midtrans)
    {
        $notification = $request->validate([
            'order_id' => 'required|string|max:50',
            'status_code' => 'required|string',
            'gross_amount' => ['required', 'string', 'regex:/\A\d+(?:\.\d{1,2})?\z/'],
            'signature_key' => 'required|string|size:128',
            'payment_type' => 'required|string',
            'currency' => 'required|string',
            'transaction_status' => 'required|string',
            'transaction_id' => 'required|string',
        ]);

        try {
            $midtrans->processNotification($notification);
        } catch (MidtransPaymentException $exception) {
            report($exception);

            return response()->json(['message' => $exception->getMessage()], 403);
        }

        return response()->json(['status' => 'ok']);
    }

    public function retry(Request $request, string $nomor, MidtransPaymentService $midtrans)
    {
        $pesanan = Pesanan::with('pembayaran')->where('nomor_pesanan', $nomor)->firstOrFail();
        abort_unless($pesanan->dapatDiaksesOleh($request->user()?->id_pengguna), 404);

        try {
            $midtrans->ensureSnapToken($pesanan);
        } catch (MidtransPaymentException $exception) {
            return back()->with('error', $exception->getMessage());
        }

        return back()->with('ok', 'Pembayaran QRIS Midtrans siap. Tekan tombol bayar untuk melanjutkan.');
    }
}
