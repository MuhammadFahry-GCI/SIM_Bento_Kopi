<?php

namespace App\Services;

use App\Exceptions\MidtransPaymentException;
use App\Models\LogAktivitas;
use App\Models\Pembayaran;
use App\Models\Pesanan;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;

class MidtransPaymentService
{
    public function ensureSnapToken(Pesanan $pesanan): string
    {
        $pembayaran = $pesanan->pembayaran;
        if (
            ! $pembayaran
            || $pembayaran->metode !== 'qris'
            || $pembayaran->status_bayar !== 'menunggu'
            || $pesanan->status_pesanan !== 'menunggu_bayar'
        ) {
            throw new MidtransPaymentException('Transaksi QRIS ini tidak lagi menunggu pembayaran.');
        }

        if (filled($pembayaran->referensi_transaksi)) {
            return $pembayaran->referensi_transaksi;
        }

        $serverKey = config('services.midtrans.server_key');
        if (! filled($serverKey) || ! filled(config('services.midtrans.client_key'))) {
            throw new MidtransPaymentException('Midtrans Sandbox belum dikonfigurasi. Isi MIDTRANS_SERVER_KEY dan MIDTRANS_CLIENT_KEY di .env.');
        }

        $pesanan->loadMissing('detail.menu');
        $items = $pesanan->detail->map(fn ($detail) => [
            'id' => (string) $detail->id_menu,
            'price' => (int) $detail->harga_satuan,
            'quantity' => (int) $detail->jumlah,
            'name' => mb_substr($detail->menu->nama_menu, 0, 50),
        ])->all();

        $payload = [
            'transaction_details' => [
                'order_id' => $pesanan->nomor_pesanan,
                'gross_amount' => (int) $pesanan->total_harga,
            ],
            'enabled_payments' => ['qris'],
            'item_details' => $items,
            'customer_details' => [
                'first_name' => mb_substr($pesanan->nama_pemesan_tampilan ?: 'Pelanggan Bento Kopi', 0, 50),
            ],
        ];

        try {
            $response = Http::withBasicAuth($serverKey, '')
                ->acceptJson()
                ->timeout(15)
                ->post(config('services.midtrans.snap_url'), $payload);
        } catch (ConnectionException $exception) {
            throw new MidtransPaymentException('Tidak dapat terhubung ke Midtrans Sandbox. Periksa koneksi lalu coba lagi.', 0, $exception);
        }

        if (! $response->successful() || ! filled($response->json('token'))) {
            $message = $response->json('error_messages.0');
            throw new MidtransPaymentException(
                is_string($message) ? 'Midtrans menolak transaksi: '.$message : 'Midtrans gagal membuat transaksi QRIS. Coba lagi beberapa saat.'
            );
        }

        $pembayaran->update(['referensi_transaksi' => $response->json('token')]);

        return $response->json('token');
    }

    public function processNotification(array $notification): void
    {
        $serverKey = config('services.midtrans.server_key');
        if (! filled($serverKey)) {
            throw new MidtransPaymentException('Midtrans Server Key belum dikonfigurasi.');
        }

        $signature = hash('sha512', $notification['order_id'].$notification['status_code'].$notification['gross_amount'].$serverKey);
        if (! hash_equals($signature, $notification['signature_key'])) {
            throw new MidtransPaymentException('Signature notifikasi Midtrans tidak valid.');
        }

        if ($notification['payment_type'] !== 'qris' || $notification['currency'] !== 'IDR') {
            throw new MidtransPaymentException('Notifikasi bukan pembayaran QRIS IDR.');
        }

        DB::transaction(function () use ($notification) {
            $pesanan = Pesanan::query()
                ->where('nomor_pesanan', $notification['order_id'])
                ->lockForUpdate()
                ->first();

            if (! $pesanan) {
                throw new MidtransPaymentException('Pesanan untuk notifikasi Midtrans tidak ditemukan.');
            }

            $pembayaran = Pembayaran::query()
                ->where('id_pesanan', $pesanan->id_pesanan)
                ->lockForUpdate()
                ->first();

            if (
                ! $pembayaran
                || $pembayaran->metode !== 'qris'
                || ! $this->amountsMatch($notification['gross_amount'], (string) $pembayaran->jumlah_bayar)
            ) {
                throw new MidtransPaymentException('Data pembayaran Midtrans tidak cocok dengan pesanan.');
            }

            if ($pembayaran->status_bayar === 'berhasil') {
                return;
            }

            $statusTransaksi = $notification['transaction_status'];
            if ($statusTransaksi === 'settlement') {
                $pembayaran->update([
                    'status_bayar' => 'berhasil',
                    'referensi_transaksi' => $notification['transaction_id'],
                    'waktu_bayar' => now(),
                ]);

                $dapatDiproses = $pesanan->status_pesanan === 'menunggu_bayar'
                    && Pesanan::query()->bisaDitanganiKasir()->whereKey($pesanan->id_pesanan)->exists();
                if ($dapatDiproses) {
                    $pesanan->update(['status_pesanan' => 'diproses']);
                    $keterangan = 'Pembayaran QRIS otomatis terverifikasi Midtrans; pesanan diproses di dapur.';
                } else {
                    $keterangan = 'Pembayaran QRIS Midtrans berhasil setelah pesanan tidak lagi aktif; perlu ditindaklanjuti kasir.';
                }

                LogAktivitas::catat('konfirmasi_bayar', 'pesanan', $pesanan->id_pesanan, $pesanan->nomor_pesanan.' - '.$keterangan);

                return;
            }

            if (in_array($statusTransaksi, ['deny', 'cancel', 'expire'], true) && $pembayaran->status_bayar === 'menunggu') {
                $pembayaran->update([
                    'status_bayar' => 'gagal',
                    'referensi_transaksi' => $notification['transaction_id'],
                ]);
            }
        });
    }

    private function amountsMatch(string $midtransAmount, string $localAmount): bool
    {
        $toMinorUnits = static function (string $amount): ?string {
            if (! preg_match('/\A\d+(?:\.\d{1,2})?\z/', $amount)) {
                return null;
            }

            [$whole, $fraction] = array_pad(explode('.', $amount, 2), 2, '');

            return ltrim($whole.str_pad($fraction, 2, '0'), '0') ?: '0';
        };

        $midtransMinorUnits = $toMinorUnits($midtransAmount);

        return $midtransMinorUnits !== null && $midtransMinorUnits === $toMinorUnits($localAmount);
    }
}
