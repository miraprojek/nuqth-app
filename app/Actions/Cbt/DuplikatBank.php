<?php

namespace App\Actions\Cbt;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\BankSoal;
use App\Models\Soal;
use App\Support\AksesKelas;
use App\Support\Cbt\HtmlSoal;

/** Menyalin bank beserta seluruh soalnya menjadi versi baru yang tidak terkunci. R1. */
final class DuplikatBank extends Action
{
    use KelolaBank;

    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Duplikat bank soal';
    }

    public function permission(): string
    {
        return 'bank_soal.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && $this->bolehBank($actor, $input);
    }

    public function rules(array $input): array
    {
        return ['bank_soal_id' => ['required', 'integer', self::bankAda()], 'nama' => ['required', 'string', 'max:150']];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $asal = BankSoal::query()->withoutGlobalScopes()->with('gambar')->findOrFail($input['bank_soal_id']);
        $pegawaiId = $actor->userId === null ? null : AksesKelas::pegawaiId($actor->userId);
        $bank = BankSoal::query()->create(['nama' => $input['nama'], 'pegawai_id' => $pegawaiId ?? $asal->pegawai_id, ...$asal->only(['unit_id', 'mapel_id', 'tingkat'])]);
        $peta = [];

        // Berkas gambar tidak pernah diubah setelah diunggah, jadi salinan cukup menunjuk berkas yang sama.
        foreach ($asal->gambar as $g) {
            $peta[$g->id] = $bank->gambar()->create([...$g->only(['path', 'mime', 'ukuran']), 'created_by' => $actor->userId])->id;
        }

        $jumlah = 0;

        foreach ($asal->soal as $s) {
            $kolom = $s->only(Soal::KOLOM_CBT);
            $kolom['pertanyaan'] = HtmlSoal::gantiGambar($s->pertanyaan, $peta);
            $kolom['pembahasan'] = HtmlSoal::gantiGambar($s->pembahasan, $peta);

            foreach (['opsi_json', 'kunci_json'] as $json) {
                if (is_array($kolom[$json])) {
                    array_walk_recursive($kolom[$json], function (mixed &$v) use ($peta): void {
                        $v = is_string($v) ? HtmlSoal::gantiGambar($v, $peta) : $v;
                    });
                }
            }

            SimpanSoalBank::soalBaru($bank)->fill([...$kolom, 'nomor' => ++$jumlah])->save();
        }

        return ActionResult::ok(data: ['id' => $bank->id, 'jumlah' => $jumlah], subject: $bank, before: [], after: ['disalin_dari' => $asal->id, 'nama' => $bank->nama, 'soal' => $jumlah], message: "Bank disalin menjadi {$bank->nama} ({$jumlah} soal).");
    }
}
