<?php

namespace App\Integrations\Payment;

/**
 * Isi webhook dalam bentuk netral. `status`: lunas|menunggu|kedaluwarsa|gagal.
 * `eventId` = kunci idempotensi (id transaksi gateway + status) sehingga kiriman ulang tidak diproses dua kali.
 */
final readonly class NotifikasiGateway
{
    public const LUNAS = 'lunas';

    public const MENUNGGU = 'menunggu';

    public const KEDALUWARSA = 'kedaluwarsa';

    public const GAGAL = 'gagal';

    public function __construct(
        public string $eventId,
        public string $orderId,
        public string $status,
        public string $statusAsli,
        public int $jumlah,
        public ?string $ref = null,
    ) {}
}
