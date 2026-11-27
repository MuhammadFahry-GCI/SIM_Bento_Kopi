<?php

namespace Tests\Unit;

use App\Models\Pembayaran;
use App\Models\Pesanan;
use App\Models\Pengguna;
use PHPUnit\Framework\TestCase;

class PesananStrukTest extends TestCase
{
    public function test_struk_is_available_for_a_paid_completed_order(): void
    {
        $pesanan = new Pesanan(['status_pesanan' => 'disajikan']);
        $pesanan->setRelation('pembayaran', new Pembayaran(['status_bayar' => 'berhasil']));

        $this->assertTrue($pesanan->strukTersedia());
    }

    public function test_struk_is_unavailable_until_the_order_is_completed_and_paid(): void
    {
        $pesanan = new Pesanan(['status_pesanan' => 'diproses']);
        $pesanan->setRelation('pembayaran', new Pembayaran(['status_bayar' => 'berhasil']));

        $this->assertFalse($pesanan->strukTersedia());

        $pesanan->setAttribute('status_pesanan', 'disajikan');
        $pesanan->setRelation('pembayaran', new Pembayaran(['status_bayar' => 'menunggu']));

        $this->assertFalse($pesanan->strukTersedia());
    }

    public function test_only_the_order_member_or_a_cashier_can_access_the_receipt(): void
    {
        $pesanan = new Pesanan(['id_member' => 17]);
        $member = new Pengguna(['peran' => 'member']);
        $member->setAttribute('id_pengguna', 17);
        $otherMember = new Pengguna(['peran' => 'member']);
        $otherMember->setAttribute('id_pengguna', 18);
        $cashier = new Pengguna(['peran' => 'kasir']);

        $this->assertTrue($pesanan->strukDapatDiaksesOleh($member));
        $this->assertTrue($pesanan->strukDapatDiaksesOleh($cashier));
        $this->assertFalse($pesanan->strukDapatDiaksesOleh($otherMember));
    }
}
