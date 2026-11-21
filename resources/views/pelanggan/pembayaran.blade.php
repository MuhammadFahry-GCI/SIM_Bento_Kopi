@extends('layouts.app')
@section('judul', 'Pembayaran ' . $pesanan->nomor_pesanan)
@section('isi')
    <div class="page-heading">
        <div><span class="eyebrow">{{ $pesanan->reservasi ? 'Pembayaran pre-order booking' : 'Pembayaran pesanan' }}</span>
            <h1>{{ $pesanan->nomor_pesanan }}</h1>
            <p>Pemesan {{ $pesanan->nama_pemesan_tampilan ?: 'Tidak dicantumkan' }} · Meja {{ $pesanan->meja->nomor_meja }}
                · {{ $pesanan->waktu_pesan->format('d/m/Y H:i') }}</p>
            @if ($pesanan->reservasi)
                <p class="small text-muted mb-0">Booking:
                    {{ $pesanan->reservasi->waktu_mulai->format('d/m/Y H:i') }}–{{ $pesanan->reservasi->waktu_selesai->format('H:i') }}
                </p>
            @endif
        </div>
        @php $sesiDitutup = $pesanan->sesiMejaDitutup(); @endphp
        <span
            class="badge {{ $pesanan->status_pesanan === 'dibatalkan' ? 'text-bg-danger' : ($sesiDitutup || $pesanan->status_pesanan === 'selesai' ? 'text-bg-secondary' : ($pesanan->pembayaran->status_bayar === 'berhasil' ? 'text-bg-success' : 'text-bg-warning')) }}">
            {{ $pesanan->status_pesanan === 'dibatalkan' ? 'Pesanan dibatalkan' : ($sesiDitutup || $pesanan->status_pesanan === 'selesai' ? 'Sesi pesanan selesai' : ($pesanan->pembayaran->status_bayar === 'berhasil' ? 'Lunas' : 'Menunggu pembayaran')) }}
        </span>
    </div>
    <div class="row g-4">
        <div class="col-lg-7">
            <div class="card h-100">
                <div class="card-body">
                    <h2 class="h5 mb-3">Rincian pesanan</h2>
                    <div class="table-responsive">
                        <table class="table align-middle">
                            <thead>
                                <tr>
                                    <th>Menu</th>
                                    <th>Jumlah</th>
                                    <th class="text-end">Subtotal</th>
                                </tr>
                            </thead>
                            <tbody>
                                @foreach ($pesanan->detail as $detail)
                                    <tr>
                                        <td>{{ $detail->menu->nama_menu }}</td>
                                        <td>{{ $detail->jumlah }}</td>
                                        <td class="text-end">Rp
                                            {{ number_format($detail->jumlah * $detail->harga_satuan, 0, ',', '.') }}</td>
                                    </tr>
                                @endforeach
                            </tbody>
                            <tfoot>
                                <tr>
                                    <th colspan="2">Total pembayaran</th>
                                    <th class="text-end">Rp {{ number_format($pesanan->total_harga, 0, ',', '.') }}</th>
                                </tr>
                            </tfoot>
                        </table>
                    </div>
                    <p class="small text-muted mt-3 mb-0">Metode:
                        {{ $pesanan->pembayaran->metode === 'qris' ? 'Cashless (QRIS / e-wallet via Midtrans)' : 'Tunai di kasir' }}
                    </p>
                </div>
            </div>
        </div>
        <div class="col-lg-5">
            <div class="card h-100">
                <div class="card-body text-center">
                    @if ($pesanan->status_pesanan === 'dibatalkan')
                        <div class="eyebrow">Pesanan dibatalkan</div>
                        <h2 class="h5">Pembayaran tidak dilanjutkan</h2>
                        <p class="text-muted">Silakan hubungi kasir jika pembayaran sudah sempat dilakukan.</p>
                    @elseif($sesiDitutup || $pesanan->status_pesanan === 'selesai')
                        <div class="eyebrow">Sesi meja ditutup</div>
                        <h2 class="h5">Pesanan sudah selesai</h2>
                        <p class="text-muted">Pesanan tidak dapat dibayar atau diproses lagi setelah sesi meja ditutup.
                            Hubungi kasir jika Anda sudah melakukan pembayaran.</p>
                    @elseif($pesanan->pembayaran->status_bayar === 'berhasil')
                        <div class="eyebrow">Pembayaran berhasil</div>
                        @if ($pesanan->reservasi && $pesanan->reservasi->waktu_mulai->isFuture())
                            <h2 class="h5">Pre-order tersimpan</h2>
                            <p class="text-muted">Pesanan akan masuk antrean dapur saat booking dimulai pada
                                {{ $pesanan->reservasi->waktu_mulai->format('d/m/Y H:i') }}.</p>
                        @else
                            <h2 class="h5">Pesanan sedang diproses di dapur</h2>
                            <p class="text-muted">Terima kasih. Status pesanan akan diperbarui otomatis.</p>
                        @endif
                    @elseif($pesanan->pembayaran->metode === 'qris')
                        <div class="eyebrow">Pembayaran cashless</div>
                        <h2 class="h5">Bayar sekarang</h2>
                        <p class="text-muted">Total <strong class="text-white">Rp
                                {{ number_format($pesanan->total_harga, 0, ',', '.') }}</strong>. Pilih QRIS, e-wallet,
                            atau metode lain di jendela pembayaran.</p>
                        @if (!empty($snapToken))
                            <button type="button" id="tombol-bayar" class="btn btn-success w-100">Bayar sekarang</button>
                            <p class="small text-muted mt-2 mb-0">Status berubah otomatis setelah pembayaran berhasil. Tidak
                                perlu menunjukkan bukti ke kasir.</p>
                        @else
                            <div class="alert alert-warning text-start mb-0" role="status">
                                Pembayaran online belum dapat disiapkan. Silakan hubungi kasir.
                            </div>
                        @endif
                    @else
                        <div class="eyebrow">Bayar tunai</div>
                        <h2 class="h5">Lakukan pembayaran di kasir</h2>
                        <p class="text-muted">Bayar sebesar <strong class="text-white">Rp
                                {{ number_format($pesanan->total_harga, 0, ',', '.') }}</strong> dan berikan nomor pesanan
                            ini kepada kasir.</p>
                        <div class="payment-order-number">{{ $pesanan->nomor_pesanan }}</div>
                        <p class="small text-muted mt-3 mb-0">Pesanan mulai diproses dapur setelah kasir mengonfirmasi
                            pembayaran.</p>
                    @endif
                    <a class="btn btn-outline-success w-100 mt-3"
                        href="{{ route('pelanggan.status', $pesanan->nomor_pesanan) }}">Lihat status pesanan</a>
                    @if (auth()->check() && auth()->user()->peran === 'kasir')
                        <a class="btn btn-outline-secondary w-100 mt-2" href="{{ route('kasir.index') }}">Kembali ke
                            kasir</a>
                    @endif
                </div>
            </div>
        </div>
    </div>
@endsection
@push('scripts')
    @php
        $menungguBayar =
            $pesanan->pembayaran->status_bayar === 'menunggu' &&
            !in_array($pesanan->status_pesanan, ['dibatalkan', 'selesai'], true) &&
            !$sesiDitutup;
    @endphp
    @if (!empty($snapToken) && $menungguBayar)
        <script src="https://app.sandbox.midtrans.com/snap/snap.js"
            data-client-key="{{ config('services.midtrans.client_key') }}"></script>
    @endif
    <script>
        let snapTerbuka = false;

        @if (!empty($snapToken) && $menungguBayar)
            document.getElementById('tombol-bayar')?.addEventListener('click', () => {
                snapTerbuka = true;
                window.snap.pay(@json($snapToken), {
                    onSuccess: () => location.reload(),
                    onPending: () => location.reload(),
                    onError: () => {
                        snapTerbuka = false;
                        Swal.fire('Gagal', 'Pembayaran gagal, silakan coba lagi.', 'error');
                    },
                    onClose: () => {
                        snapTerbuka = false;
                    }
                });
            });
        @endif

        @if ($menungguBayar)
            // Muat ulang tiap 15 detik, kecuali jendela pembayaran sedang terbuka
            setInterval(() => {
                if (!snapTerbuka) location.reload();
            }, 15000);
        @endif
    </script>
@endpush
