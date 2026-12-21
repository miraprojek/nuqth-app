<?php

namespace App\Livewire\Cbt;

use App\Actions\Akademik\Ujian\CatatKejadianCbt;
use App\Actions\Akademik\Ujian\SelesaikanUjian;
use App\Actions\Akademik\Ujian\SimpanJawaban;
use App\Agent\ActionResult;
use App\Agent\ActionRunner;
use App\Enums\JenisSoal;
use App\Enums\StatusPeserta;
use App\Models\Jawaban;
use App\Models\Soal;
use App\Models\SoalOpsi;
use App\Models\Ujian;
use App\Models\UjianPeserta;
use App\Support\Akademik\TeksSoal;
use Illuminate\Contracts\View\View;
use Illuminate\Validation\ValidationException;
use Livewire\Attributes\Computed;
use Livewire\Attributes\Layout;
use Livewire\Attributes\Locked;
use Livewire\Attributes\Renderless;
use Livewire\Attributes\Title;
use Livewire\Component;

/**
 * Layar pengerjaan CBT bebas distraksi (SPEC §6.3, §15A): satu soal per layar, navigasi nomor,
 * penghitung waktu, status simpan jawaban, deteksi pindah tab (dicatat tanpa merusak tampilan),
 * dan layar jeda dari pengawas. Semua penulisan lewat Action; jawaban disimpan tanpa render ulang.
 *
 * @property-read UjianPeserta $peserta
 * @property-read Ujian $ujian
 * @property-read list<array<string, mixed>> $soal
 */
#[Layout('layouts.cbt')]
#[Title('Ujian')]
final class Kerjakan extends Component
{
    #[Locked]
    public int $pesertaId = 0;

    /** @var array<string, mixed> soal_id => jawaban awal (dimuat sekali) */
    #[Locked]
    public array $jawabanAwal = [];

    /** @var array<string, bool> */
    #[Locked]
    public array $raguAwal = [];

    #[Locked]
    public bool $selesai = false;

    /** @var array<int, array<int, int>> soal_id => (id opsi => kode) */
    private array $kodeJodoh = [];

    public function mount(): void
    {
        $id = SesiCbt::pesertaId();
        $peserta = $id === null ? null : UjianPeserta::query()->find($id);

        if ($peserta === null) {
            SesiCbt::keluar();
            $this->redirectRoute('cbt.masuk', navigate: false);

            return;
        }

        $this->pesertaId = $peserta->id;
        $this->selesai = $peserta->status === StatusPeserta::Selesai;

        foreach (Jawaban::query()->where('ujian_peserta_id', $peserta->id)->get() as $j) {
            $this->jawabanAwal[(string) $j->soal_id] = $this->sandikanJodoh($j->soal_id, $j->jawaban);
            $this->raguAwal[(string) $j->soal_id] = $j->ragu;
        }
    }

    #[Computed]
    public function peserta(): UjianPeserta
    {
        return UjianPeserta::query()->with(['santri' => fn ($q) => $q->withoutGlobalScopes(), 'kelas' => fn ($q) => $q->withoutGlobalScopes()])->findOrFail($this->pesertaId);
    }

    #[Computed]
    public function ujian(): Ujian
    {
        return Ujian::query()->withoutGlobalScopes()->with(['mapel' => fn ($q) => $q->withoutGlobalScopes()])->findOrFail($this->peserta->ujian_id);
    }

    /**
     * Soal sesuai urutan acak peserta, opsi sesuai urutan acak, teks sudah dirender aman (Arab/rumus).
     *
     * @return list<array{id: int, jenis: string, arah: string, arab: bool, html: string, opsi: list<array{id: int, huruf: string, html: string, arah: string}>, pasangan: list<array{id: int, html: string}>}>
     */
    #[Computed]
    public function soal(): array
    {
        $urutan = array_map('intval', (array) $this->peserta->urutan_soal);
        $urutanOpsi = $this->peserta->urutan_opsi ?? [];
        $daftar = Soal::query()->withoutGlobalScopes()->withTrashed()->with('opsi')->whereIn('id', $urutan)->get()->keyBy('id');
        $hasil = [];

        foreach ($urutan as $id) {
            /** @var Soal|null $s */
            $s = $daftar->get($id);

            if ($s === null) {
                continue;
            }

            $opsi = $s->opsi->keyBy('id');
            $ids = array_map('intval', $urutanOpsi[$id] ?? $opsi->keys()->all());
            $tampil = [];
            $pasangan = [];

            foreach ($ids as $i => $oid) {
                $o = $opsi->get($oid);

                if ($o === null) {
                    continue;
                }

                $tampil[] = ['id' => $o->id, 'huruf' => chr(65 + $i), 'html' => (string) TeksSoal::html($o->teks), 'arah' => TeksSoal::arah($o->teks)];

                if ($s->jenis === JenisSoal::Menjodohkan) {
                    $pasangan[$o->id] = e((string) $o->pasangan);
                }
            }

            // Kolom kanan memakai kode acak per peserta: id opsinya = kunci, jadi tidak boleh sampai ke browser.
            $kode = $this->kodeJodoh($id);
            $pasangan = array_map(fn (int $oid): array => ['id' => $kode[$oid], 'html' => $pasangan[$oid] ?? ''], array_keys($kode));

            $hasil[] = [
                'id' => $s->id,
                'jenis' => $s->jenis->value,
                'arah' => TeksSoal::arah($s->pertanyaan),
                'arab' => TeksSoal::dominanArab($s->pertanyaan),
                'html' => (string) TeksSoal::html($s->pertanyaan),
                'opsi' => $tampil,
                'pasangan' => $pasangan,
            ];
        }

        return $hasil;
    }

    /**
     * Simpan satu jawaban (dipanggil Alpine, tanpa render ulang agar fokus kursor tidak hilang).
     *
     * @return array{ok: bool, pesan: string|null, pada: string|null, sisa: int|null, status: string|null}
     */
    #[Renderless]
    public function simpan(int $soalId, mixed $jawaban, bool $ragu = false): array
    {
        return $this->jalankan(fn () => app(ActionRunner::class)->run(app(SimpanJawaban::class), SesiCbt::peserta($this->pesertaId), [
            'peserta_id' => $this->pesertaId,
            'sesi_id' => SesiCbt::sesiId(),
            'soal_id' => $soalId,
            'jawaban' => $this->uraikanJodoh($soalId, $jawaban),
            'ragu' => $ragu,
        ]));
    }

    /**
     * id opsi → kode kolom kanan (1..n). Urutannya dari HMAC sehingga tidak bisa dihitung ulang di browser.
     * Kosong bila soal ini bukan menjodohkan.
     *
     * @return array<int, int>
     */
    private function kodeJodoh(int $soalId): array
    {
        if (isset($this->kodeJodoh[$soalId])) {
            return $this->kodeJodoh[$soalId];
        }

        $soal = Soal::query()->withoutGlobalScopes()->withTrashed()->with('opsi')->find($soalId);

        if ($soal?->jenis !== JenisSoal::Menjodohkan || $soal->opsi->isEmpty()) {
            return $this->kodeJodoh[$soalId] = [];
        }

        $sidik = fn (int $id): string => hash_hmac('sha256', "jodoh|{$this->pesertaId}|{$id}", (string) config('app.key'));
        $ids = $soal->opsi->map(fn (SoalOpsi $o): int => $o->id)->all();
        usort($ids, fn (int $a, int $b): int => strcmp($sidik($a), $sidik($b)));

        return $this->kodeJodoh[$soalId] = array_combine($ids, range(1, count($ids)));
    }

    /** Jawaban tersimpan (id opsi) → kode untuk browser. */
    private function sandikanJodoh(int $soalId, mixed $jawaban): mixed
    {
        return $this->petakan($this->kodeJodoh($soalId), $jawaban);
    }

    /** Kode dari browser → id opsi untuk disimpan. */
    private function uraikanJodoh(int $soalId, mixed $jawaban): mixed
    {
        return $this->petakan(array_flip($this->kodeJodoh($soalId)), $jawaban);
    }

    /** @param  array<int, int>  $peta */
    private function petakan(array $peta, mixed $jawaban): mixed
    {
        return $peta === [] || ! is_array($jawaban)
            ? $jawaban
            : array_map(fn (mixed $v): ?int => is_numeric($v) ? ($peta[(int) $v] ?? null) : null, $jawaban);
    }

    /** @return array{ok: bool, pesan: string|null, pada: string|null, sisa: int|null, status: string|null} */
    #[Renderless]
    public function pindahTab(int $detik = 0): array
    {
        return $this->jalankan(fn () => app(ActionRunner::class)->run(app(CatatKejadianCbt::class), SesiCbt::peserta($this->pesertaId), [
            'peserta_id' => $this->pesertaId,
            'sesi_id' => SesiCbt::sesiId(),
            'jenis' => 'pindah_tab',
            'detik' => max(0, min($detik, 86400)),
        ]));
    }

    /**
     * Detak tiap ±15 detik: sisa waktu resmi dari server & status jeda.
     *
     * @return array{status: string, sisa: int, sesi_sah: bool}
     */
    #[Renderless]
    public function detak(): array
    {
        $p = UjianPeserta::query()->findOrFail($this->pesertaId);

        return [
            'status' => $p->status->value,
            'sisa' => $p->sisaDetik(),
            'sesi_sah' => $p->sesi_id !== null && hash_equals($p->sesi_id, SesiCbt::sesiId()),
        ];
    }

    public function selesaikan(): void
    {
        try {
            app(ActionRunner::class)->run(app(SelesaikanUjian::class), SesiCbt::peserta($this->pesertaId), [
                'peserta_id' => $this->pesertaId,
                'sesi_id' => SesiCbt::sesiId(),
            ]);
        } catch (ValidationException) {
            // Sudah selesai/ditutup pengawas: tetap tampilkan layar selesai.
        }

        unset($this->peserta);
        $this->selesai = true;
        SesiCbt::keluar();
    }

    /**
     * @param  callable(): ActionResult  $kerja
     * @return array{ok: bool, pesan: string|null, pada: string|null, sisa: int|null, status: string|null}
     */
    private function jalankan(callable $kerja): array
    {
        try {
            $hasil = $kerja();

            return [
                'ok' => $hasil->isOk(),
                'pesan' => $hasil->isOk() ? null : $hasil->message,
                'pada' => is_array($hasil->data) ? ($hasil->data['tersimpan'] ?? null) : null,
                'sisa' => is_array($hasil->data) ? ($hasil->data['sisa_detik'] ?? null) : null,
                'status' => null,
            ];
        } catch (ValidationException $e) {
            $p = UjianPeserta::query()->find($this->pesertaId);

            return ['ok' => false, 'pesan' => collect($e->errors())->flatten()->first(), 'pada' => null, 'sisa' => $p?->sisaDetik(), 'status' => $p?->status->value];
        }
    }

    public function render(): View
    {
        return view('livewire.cbt.kerjakan');
    }
}
