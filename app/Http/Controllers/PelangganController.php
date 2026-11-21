<?php

namespace App\Http\Controllers;

use App\Models\KategoriMenu;
use App\Models\Meja;
use App\Models\Pesanan;
use App\Services\MidtransService;
use App\Services\PesananService;
use Illuminate\Http\Request;

class PelangganController extends Controller
{
    public function form(string $nomor)
    {
        $meja = Meja::where('nomor_meja', $nomor)->firstOrFail();
        if (PesananService::bookingMengunciPesanan($meja, false, auth()->user()?->peran === 'kasir')) {
            return back()->with('error', PesananService::pesanMejaTerkunci());
        }
        $kategori = KategoriMenu::with(['menu' => fn($q) => $q->where('tersedia', 1)->orderBy('nama_menu')])->get();
        return view('pelanggan.pesan', compact('meja', 'kategori'));
    }

    public function kirim(Request $request, string $nomor)
    {
        $meja = Meja::where('nomor_meja', $nomor)->firstOrFail();
        if (PesananService::bookingMengunciPesanan($meja, false, $request->user()?->peran === 'kasir')) {
            return back()
                ->withInput()
                ->with('error', PesananService::pesanMejaTerkunci());
        }

        $data = $request->validate([
            'items' => 'required|array',
            'items.*' => 'nullable|integer|min:0|max:20',
            'nama_pemesan' => 'required|string|max:100',
            'catatan' => 'nullable|string|max:500',
            'metode' => 'required|in:qris,tunai',
        ]);

        $pesanan = PesananService::buat($meja, $data, null);
        return redirect()->route('pelanggan.pembayaran', $pesanan->nomor_pesanan);
    }

    public function pembayaran(string $nomor)
    {
        $pesanan = Pesanan::with(['meja', 'detail.menu', 'pembayaran', 'member'])
            ->where('nomor_pesanan', $nomor)->firstOrFail();
        abort_unless($pesanan->dapatDiaksesOleh(auth()->id()), 404);

        $snapToken = null;

        // Jalur Midtrans hanya untuk metode cashless ('qris') yang masih menunggu bayar
        if (
            $pesanan->pembayaran->metode === 'qris'
            && $pesanan->pembayaran->status_bayar === 'menunggu'
            && $pesanan->status_pesanan === 'menunggu_bayar'
            && !$pesanan->sesiMejaDitutup()
        ) {
            // Tanya status ke Midtrans dulu (berguna di localhost yang belum punya webhook)
            $statusMidtrans = MidtransService::sinkron($pesanan);
            $pesanan->refresh()->load(['meja', 'detail.menu', 'pembayaran', 'member']);

            // Kalau masih menunggu, siapkan token Snap (dipakai ulang kalau sudah ada)
            if ($pesanan->pembayaran->status_bayar === 'menunggu') {
                $snapToken = $pesanan->pembayaran->snap_token;
                if (!$snapToken && (!$pesanan->pembayaran->referensi_transaksi || $statusMidtrans === 'not_found')) {
                    $snapToken = MidtransService::buatSnapToken($pesanan);
                }
            }
        }

        return view('pelanggan.pembayaran', compact('pesanan', 'snapToken'));
    }

    public function status(string $nomor)
    {
        $pesanan = Pesanan::with(['meja', 'detail.menu', 'pembayaran', 'member'])->where('nomor_pesanan', $nomor)->firstOrFail();
        abort_unless($pesanan->dapatDiaksesOleh(auth()->id()), 404);
        return view('pelanggan.status', compact('pesanan'));
    }
}
