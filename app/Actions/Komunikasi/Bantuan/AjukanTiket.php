<?php

namespace App\Actions\Komunikasi\Bantuan;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\StatusLayanan;
use App\Integrations\Ai\AiGateway;
use App\Models\Tiket;
use App\Models\TiketBalasan;
use App\Models\User;
use App\Support\Keuangan\Penomoran;
use App\Support\Notifikasi\Notifikasi;
use App\Support\Notifikasi\Penerima;
use Illuminate\Validation\Rule;

/**
 * Ajukan tiket Pusat Bantuan. Jawaban pertama dari AiGateway (KB + LLM opsional, PII disaring) langsung tercatat
 * sebagai balasan AI bertanda yakin/tidak yakin; tiket tetap terbuka untuk petugas (D-099). R1.
 *
 * Input: kategori, judul, isi, prioritas?, unit_id?
 */
final class AjukanTiket extends Action
{
    public const KATEGORI = ['akun' => 'Akun & login', 'keuangan' => 'Tagihan & pembayaran', 'akademik' => 'Nilai & rapor',
        'kesantrian' => 'Kesantrian & asrama', 'aplikasi' => 'Penggunaan aplikasi', 'lainnya' => 'Lainnya'];

    public function __construct(private readonly AiGateway $ai, private readonly Notifikasi $notifikasi) {}

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Ajukan tiket bantuan';
    }

    public function permission(): string
    {
        return 'tiket.ajukan';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return $actor->userId !== null && parent::authorize($actor, $input);
    }

    public function rules(array $input): array
    {
        return [
            'kategori' => ['required', Rule::in(array_keys(self::KATEGORI))],
            'judul' => ['required', 'string', 'max:191'],
            'isi' => ['required', 'string', 'max:5000'],
            'prioritas' => ['nullable', Rule::in(['rendah', 'sedang', 'tinggi'])],
            'unit_id' => ['nullable', 'integer', 'exists:units,id'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $pelapor = User::query()->findOrFail((int) $actor->userId);
        $t = Tiket::query()->create([
            'nomor' => Penomoran::berikut('tiket', 'TK-'.now()->format('Ym').'-'), 'unit_id' => $input['unit_id'] ?? null,
            'pelapor_id' => $pelapor->id, 'kategori' => $input['kategori'], 'judul' => $input['judul'], 'isi' => $input['isi'],
            'prioritas' => $input['prioritas'] ?? 'sedang', 'status' => StatusLayanan::Baru,
        ]);

        $jawaban = $this->ai->jawabBantuan($t->judul."\n".$t->isi, [$pelapor->name], $pelapor->id);
        $t->forceFill(['ai_jawaban' => $jawaban->teks, 'ai_yakin' => $jawaban->yakin, 'ai_penyedia' => $jawaban->penyedia,
            'kb_artikel_id' => $jawaban->artikelId, 'status' => StatusLayanan::Dijawab])->save();
        TiketBalasan::query()->create(['tiket_id' => $t->id, 'user_id' => null, 'dari_ai' => true, 'isi' => $jawaban->teks]);

        $this->notifikasi->kirim('persetujuan_internal', Penerima::pemegangIzin('tiket.tangani', $t->unit_id),
            ['jenis' => 'tiket bantuan', 'judul' => "{$t->nomor} — {$t->judul}"], ['kanal' => ['inapp'], 'kunci' => "tiket:{$t->id}"]);

        return ActionResult::ok(data: ['id' => $t->id, 'nomor' => $t->nomor, 'ai_yakin' => $jawaban->yakin], subject: $t, before: [],
            after: ['nomor' => $t->nomor, 'kategori' => $t->kategori, 'ai_penyedia' => $jawaban->penyedia, 'ai_yakin' => $jawaban->yakin],
            message: "Tiket {$t->nomor} terkirim. ".($jawaban->yakin ? 'Jawaban otomatis tersedia.' : 'Petugas akan membalas.'));
    }
}
