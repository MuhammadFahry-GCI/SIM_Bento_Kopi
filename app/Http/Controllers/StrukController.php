<?php

namespace App\Http\Controllers;

use App\Models\Pesanan;

class StrukController extends Controller
{
    public function show(string $nomor)
    {
        $pesanan = Pesanan::with(['meja', 'reservasi', 'detail.menu', 'pembayaran', 'member', 'kasir'])
            ->where('nomor_pesanan', $nomor)
            ->firstOrFail();
        $pengguna = request()->user();

        abort_unless($pesanan->strukDapatDiaksesOleh($pengguna), 404);
        abort_unless($pesanan->strukTersedia(), 404);

        return view('pesanan.struk', compact('pesanan'));
    }
}
