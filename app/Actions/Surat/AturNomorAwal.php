<?php

namespace App\Actions\Surat;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Enums\JenisSurat;
use App\Models\SuratKeluar;
use App\Support\AksesUnit;
use App\Support\Surat\ProfilSurat;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\Rule;

/** Catat nomor terakhir yang sudah dipakai di luar aplikasi, supaya surat berikutnya meneruskan urutannya (D-225). R2. Input: unit_id?, jenis, tahun, terakhir */
final class AturNomorAwal extends Action
{
    public function risk(): Risk
    {
        return Risk::R2;
    }

    public function title(): string
    {
        return 'Atur nomor surat terakhir';
    }

    public function permission(): string
    {
        return 'surat_resmi.profil';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && AksesUnit::boleh($actor, self::id($input, 'unit_id'));
    }

    public function rules(array $input): array
    {
        return [
            'unit_id' => ['nullable', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
            'jenis' => ['required', Rule::in(array_column(JenisSurat::resmi(), 'value'))],
            'tahun' => ['required', 'integer', 'between:2000,2100'],
            'terakhir' => ['required', 'integer', 'between:0,99999'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $kunci = ['kunci_penerbit' => ProfilSurat::kunci(self::id($input, 'unit_id')), 'jenis' => $input['jenis'], 'tahun' => (int) $input['tahun']];
        DB::table('surat_counter')->insertOrIgnore([...$kunci, 'terakhir' => 0]);
        $lama = (int) DB::table('surat_counter')->where($kunci)->lockForUpdate()->value('terakhir');
        $terbit = (int) SuratKeluar::query()->withoutGlobalScopes()->where('kunci_penerbit', $kunci['kunci_penerbit'])->where('jenis_surat', $kunci['jenis'])->where('tahun', $kunci['tahun'])->max('urut');

        if ((int) $input['terakhir'] < $terbit) {
            return ActionResult::rejected("Nomor {$terbit} sudah terbit dari aplikasi. Nomor terakhir tidak boleh lebih kecil.");
        }

        DB::table('surat_counter')->where($kunci)->update(['terakhir' => (int) $input['terakhir']]);

        return ActionResult::ok(data: $kunci, before: ['terakhir' => $lama], after: [...$kunci, 'terakhir' => (int) $input['terakhir']], message: 'Surat berikutnya bernomor urut '.((int) $input['terakhir'] + 1).'.');
    }
}
