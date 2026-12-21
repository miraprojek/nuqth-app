<?php

namespace App\Integrations\Ai;

/**
 * Satu permintaan ke AiGateway (D-128). `fitur` menentukan kuota & pencatatan: bantuan | pemandu | tutor | soal | esai.
 */
final readonly class PermintaanAi
{
    /**
     * @param  list<array{peran: string, isi: string}>  $pesan  riwayat; pesan terakhir = pertanyaan pengguna
     * @param  list<string>  $namaDisamarkan  nama orang yang wajib diganti alias sebelum dikirim
     */
    public function __construct(
        public string $fitur,
        public string $sistem,
        public array $pesan,
        public ?int $userId = null,
        public ?int $agentTokenId = null,
        public array $namaDisamarkan = [],
        public ?int $maksToken = null,
    ) {}

    public function pertanyaan(): string
    {
        $akhir = $this->pesan === [] ? null : $this->pesan[array_key_last($this->pesan)];

        return $akhir['isi'] ?? '';
    }
}
