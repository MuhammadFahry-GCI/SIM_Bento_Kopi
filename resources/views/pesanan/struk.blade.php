@extends('layouts.app')
@section('judul', 'Struk ' . $pesanan->nomor_pesanan)
@section('body_class', 'receipt-page')
@section('isi')
<style>
    .receipt-paper { width: min(100%, 560px); margin: 0 auto; padding: 2rem; border: 1px solid var(--bento-border); border-radius: 16px; color: var(--bento-ink); background: var(--bento-surface); }
    .receipt-brand { text-align: center; }
    .receipt-brand img { width: 64px; height: 64px; object-fit: contain; }
    .receipt-items { width: 100%; margin-top: 1.5rem; border-collapse: collapse; }
    .receipt-items th, .receipt-items td { padding: .55rem 0; border-bottom: 1px dashed var(--bento-border); text-align: left; vertical-align: top; }
    .receipt-items th:last-child, .receipt-items td:last-child { text-align: right; white-space: nowrap; }
    .receipt-total { display: flex; justify-content: space-between; gap: 1rem; padding-top: 1rem; font-size: 1.1rem; font-weight: 800; }
    @media print {
        @page { size: 80mm auto; margin: 4mm; }
        body.receipt-page { color: #172019 !important; background: #fff !important; font-size: 9pt; }
        .receipt-page .app-sidebar, .receipt-page .app-navbar, .receipt-page .sidebar-backdrop, .receipt-page .no-print { display: none !important; }
        .receipt-page .app-content { margin: 0 !important; }
        .receipt-page .app-main { width: 100% !important; max-width: none !important; min-height: 0 !important; margin: 0 !important; padding: 0 !important; }
        .receipt-paper { width: 100%; margin: 0; padding: 0; border: 0; border-radius: 0; color: #172019 !important; background: #fff !important; box-shadow: none !important; }
        .receipt-paper, .receipt-paper * { color: #172019 !important; }
        .receipt-items th, .receipt-items td { border-color: #adb5ae !important; }
    }
</style>

<div class="page-heading no-print">
    <div><span class="eyebrow">Transaksi selesai</span><h1>Struk pembayaran</h1><p>Struk pesanan {{ $pesanan->nomor_pesanan }}.</p></div>
    <button class="btn btn-success" type="button" onclick="window.print()">Cetak struk</button>
</div>
<article class="receipt-paper">
    <header class="receipt-brand">
        <img src="{{ asset('images.jpg') }}" alt="">
        <h2 class="h5 mt-2 mb-1">BENTO KOPI PEKANBARU</h2>
        <div class="small text-muted">Bukti pembayaran pesanan</div>
    </header>
    <hr>
    <div class="d-flex justify-content-between gap-3"><span>Nomor pesanan</span><strong>{{ $pesanan->nomor_pesanan }}</strong></div>
    <div class="d-flex justify-content-between gap-3 mt-1"><span>Tanggal</span><span>{{ $pesanan->waktu_pesan->format('d/m/Y H:i') }}</span></div>
    <div class="d-flex justify-content-between gap-3 mt-1"><span>Meja</span><span>{{ $pesanan->meja->nomor_meja }}</span></div>
    <div class="d-flex justify-content-between gap-3 mt-1"><span>Pemesan</span><span>{{ $pesanan->nama_pemesan_tampilan ?: 'Pelanggan' }}</span></div>

    <table class="receipt-items">
        <thead><tr><th>Menu</th><th>Jumlah</th><th>Subtotal</th></tr></thead>
        <tbody>
            @foreach($pesanan->detail as $detail)
                <tr>
                    <td>{{ $detail->menu?->nama_menu ?? 'Menu tidak tersedia' }}<br><span class="small text-muted">Rp {{ number_format($detail->harga_satuan, 0, ',', '.') }} / item</span></td>
                    <td>{{ $detail->jumlah }}×</td>
                    <td>Rp {{ number_format($detail->jumlah * $detail->harga_satuan, 0, ',', '.') }}</td>
                </tr>
            @endforeach
        </tbody>
    </table>
    <div class="receipt-total"><span>Total dibayar</span><span>Rp {{ number_format($pesanan->total_harga, 0, ',', '.') }}</span></div>
    <div class="d-flex justify-content-between gap-3 mt-2"><span>Metode</span><span>{{ $pesanan->pembayaran->metode === 'qris' ? 'QRIS' : 'Tunai' }}</span></div>
    <div class="d-flex justify-content-between gap-3 mt-1"><span>Status pembayaran</span><strong>LUNAS</strong></div>
    <div class="d-flex justify-content-between gap-3 mt-1"><span>Waktu pembayaran</span><span>{{ $pesanan->pembayaran->waktu_bayar?->format('d/m/Y H:i') ?? '—' }}</span></div>
    @if($pesanan->kasir)
        <div class="d-flex justify-content-between gap-3 mt-1"><span>Kasir</span><span>{{ $pesanan->kasir->nama_lengkap }}</span></div>
    @endif
    @if($pesanan->catatan)
        <div class="small mt-3"><strong>Catatan:</strong> {{ $pesanan->catatan }}</div>
    @endif
    <hr>
    <p class="small text-center text-muted mb-0">Terima kasih telah berkunjung ke Bento Kopi.</p>
</article>
@endsection
