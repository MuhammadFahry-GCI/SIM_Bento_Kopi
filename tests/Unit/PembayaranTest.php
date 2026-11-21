<?php

namespace Tests\Unit;

use App\Models\Pembayaran;
use PHPUnit\Framework\TestCase;

class PembayaranTest extends TestCase
{
    public function test_snap_token_can_be_mass_assigned(): void
    {
        $pembayaran = new Pembayaran(['snap_token' => 'snap-token-123']);

        $this->assertSame('snap-token-123', $pembayaran->snap_token);
    }
}
