<?php

namespace App\Services;

use App\Models\LogAktivitas;
use App\Models\Pesanan;
use App\Models\ReservasiMeja;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use App\Models\Pembayaran;
use Illuminate\Support\Str;
use Illuminate\Support\Facades\Http;

class MidtransService
{
    public static function init(): void
    {
        // Pembayaran memakai HTTP Midtrans sehingga tidak bergantung pada SDK PHP.
    }

    public static function buatSnapToken(Pesanan $pesanan): string
    {
        self::init();
        $pesanan->loadMissing('detail.menu', 'pembayaran');

        // order_id harus unik di Midtrans (maks. 50 karakter), jadi diberi akhiran acak
        $orderId = $pesanan->nomor_pesanan . '-' . Str::upper(Str::random(5));

        $params = [
            'transaction_details' => [
                'order_id'     => $orderId,
                'gross_amount' => (int) $pesanan->total_harga,
            ],
            'item_details' => $pesanan->detail->map(fn($d) => [
                'id'       => (string) $d->id_menu,
                'price'    => (int) $d->harga_satuan,
                'quantity' => (int) $d->jumlah,
                'name'     => mb_substr($d->menu->nama_menu, 0, 50),
            ])->values()->all(),
            'customer_details' => [
                'first_name' => $pesanan->nama_pemesan_tampilan ?: 'Pelanggan',
            ],
            'expiry' => ['unit' => 'minutes', 'duration' => 30],
        ];

        $serverKey = config('services.midtrans.server_key');
        $response = Http::withBasicAuth((string) $serverKey, '')
            ->acceptJson()
            ->timeout(15)
            ->post((string) config('services.midtrans.snap_url'), $params);

        if (!$response->successful() || !filled($response->json('token'))) {
            throw new \RuntimeException('Gagal membuat pembayaran Midtrans. Silakan coba lagi.');
        }

        $token = (string) $response->json('token');

        // Simpan token dan order_id Midtrans-nya
        $pesanan->pembayaran->update([
            'snap_token'          => $token,
            'referensi_transaksi' => $orderId,
        ]);

        return $token;
    }

    /** Tanya status langsung ke Midtrans (berguna di localhost tanpa webhook). */
    public static function sinkron(Pesanan $pesanan): ?string
    {
        $orderId = $pesanan->pembayaran?->referensi_transaksi;
        if (!$orderId) return null;

        self::init();
        try {
            $serverKey = config('services.midtrans.server_key');
            $response = Http::withBasicAuth((string) $serverKey, '')
                ->acceptJson()
                ->timeout(15)
                ->get(rtrim((string) config('services.midtrans.status_url'), '/') . '/' . rawurlencode($orderId) . '/status');

            if ($response->status() === 404) {
                return 'not_found';
            }
            if (!$response->successful()) {
                return null;
            }

            $status = $response->json();
            self::terapkan(
                $orderId,
                (string) ($status['transaction_status'] ?? ''),
                $status['fraud_status'] ?? null,
                $status['gross_amount'] ?? null
            );

            return $status['transaction_status'] ?? null;
        } catch (\Throwable $e) {
            if ((int) $e->getCode() === 404) {
                return 'not_found';
            }

            Log::warning('Gagal menyinkronkan status transaksi Midtrans.', [
                'order_id' => $orderId,
                'code' => $e->getCode(),
            ]);

            return null;
        }
    }

    public static function terapkan(
        string $orderId,
        string $transaksi,
        ?string $fraud = null,
        ?string $grossAmount = null
    ): void
    {
        DB::transaction(function () use ($orderId, $transaksi, $fraud, $grossAmount) {
            // Cari pembayaran lewat order_id Midtrans (yang sekarang ada akhiran acaknya)
            $idPesanan = Pembayaran::where('referensi_transaksi', $orderId)->value('id_pesanan');
            if (!$idPesanan && $grossAmount !== null && preg_match('/\A(.+)-[A-Z0-9]{5}\z/', $orderId, $matches)) {
                $idPesanan = Pesanan::where('nomor_pesanan', $matches[1])->value('id_pesanan');
            }
            if (!$idPesanan) return;

            $p = Pesanan::with('pembayaran')->lockForUpdate()->find($idPesanan);
            if (!$p || !$p->pembayaran) return;
            if ($p->pembayaran->status_bayar !== 'menunggu' || $p->status_pesanan !== 'menunggu_bayar') return; // idempoten
            if ($grossAmount !== null && !self::jumlahSama($grossAmount, (string) $p->pembayaran->jumlah_bayar)) return;

            $lunas = $transaksi === 'settlement' || ($transaksi === 'capture' && $fraud === 'accept');

            if ($lunas) {
                $p->pembayaran->update([
                    'status_bayar' => 'berhasil',
                    'referensi_transaksi' => $orderId,
                    'waktu_bayar' => now(),
                ]);
                ReservasiMeja::where('id_pesanan', $p->id_pesanan)
                    ->where('status_reservasi', 'menunggu_pembayaran')
                    ->update(['status_reservasi' => 'dipesan']);
                $p->update(['status_pesanan' => 'diproses']);
                LogAktivitas::catat(
                    'konfirmasi_bayar',
                    'pesanan',
                    $p->id_pesanan,
                    $p->nomor_pesanan . ' - pembayaran Midtrans berhasil'
                );
            } elseif (in_array($transaksi, ['expire', 'cancel'], true)) {
                // alasan_batal wajib diisi oleh CHECK constraint di tabel pesanan
                $p->update(['status_pesanan' => 'dibatalkan', 'alasan_batal' => 'Pembayaran Midtrans ' . $transaksi]);
                $p->pembayaran->update(['status_bayar' => 'gagal']);
                ReservasiMeja::where('id_pesanan', $p->id_pesanan)
                    ->whereIn('status_reservasi', ['menunggu_pembayaran', 'dipesan'])
                    ->update(['status_reservasi' => 'dibatalkan']);
                LogAktivitas::catat('batal_pesanan', 'pesanan', $p->id_pesanan, 'Midtrans ' . $transaksi);
            }
        });
    }

    private static function jumlahSama(string $midtransAmount, string $jumlahBayar): bool
    {
        $keSen = static function (string $amount): ?string {
            if (!preg_match('/\A\d+(?:\.\d{1,2})?\z/', $amount)) {
                return null;
            }

            [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');

            return ltrim($whole . str_pad($fraction, 2, '0'), '0') ?: '0';
        };

        $midtransSen = $keSen($midtransAmount);

        return $midtransSen !== null && $midtransSen === $keSen($jumlahBayar);
    }
}
