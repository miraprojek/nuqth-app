<?php

namespace App\Integrations\Payment;

/**
 * Registri driver payment gateway. Driver aktif dipilih di pengaturan `keuangan.gateway` (nonaktif|midtrans|xendit).
 */
final class PaymentGateways
{
    /** @var array<string, class-string<GatewayPembayaran>> */
    public const DRIVER = ['midtrans' => MidtransDriver::class, 'xendit' => XenditDriver::class];

    public function dikenal(string $nama): bool
    {
        return isset(self::DRIVER[$nama]);
    }

    public function driver(string $nama): GatewayPembayaran
    {
        if (! $this->dikenal($nama)) {
            throw new GagalGateway("Gateway {$nama} tidak dikenal.");
        }

        return app(self::DRIVER[$nama]);
    }

    /** Nama driver aktif, atau null bila gateway dinonaktifkan. */
    public function aktif(): ?string
    {
        $nama = (string) pengaturan('keuangan.gateway', 'nonaktif');

        return $this->dikenal($nama) ? $nama : null;
    }
}
