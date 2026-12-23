<?php

namespace App\Actions\Potensi\Master;

use App\Actions\Action;
use App\Agent\ActionResult;
use App\Agent\Actor;
use App\Agent\Risk;
use App\Models\PotensiTeks;
use App\Support\AksesUnit;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

/** Simpan teks konsep, template narasi, arketipe, atau label catatan. Tanpa unit = bawaan (hanya pengguna semua unit). R1. */
final class SimpanTeksPotensi extends Action
{
    public function risk(): Risk
    {
        return Risk::R1;
    }

    public function title(): string
    {
        return 'Simpan teks potensi';
    }

    public function permission(): string
    {
        return 'potensi.kelola';
    }

    public function authorize(Actor $actor, array $input): bool
    {
        return parent::authorize($actor, $input) && AksesUnit::boleh($actor, self::id($input, 'unit_id'));
    }

    public function rules(array $input): array
    {
        return [
            'unit_id' => ['present', 'nullable', 'integer', Rule::exists('units', 'id')->whereNull('deleted_at')],
            'jenis_analisis' => ['sometimes', 'string', 'max:12'],
            'kategori' => ['required', 'string', 'max:40'],
            'kunci' => ['required', 'string', 'max:60'],
            'judul' => ['nullable', 'string', 'max:200'],
            'isi' => ['required', 'string', 'max:5000'],
            'bidang' => ['nullable', 'string', 'max:500'],
            'aktif' => ['sometimes', 'boolean'],
        ];
    }

    public function handle(Actor $actor, array $input): ActionResult
    {
        $jenis = $input['jenis_analisis'] ?? 'KM';
        $kunci = ['jenis_analisis' => $jenis, 'kategori' => $input['kategori'], 'kunci' => $input['kunci']];
        $dasar = PotensiTeks::query()->withoutGlobalScope('unit')->whereNull('unit_id')->where($kunci)->first();

        if ($dasar === null) {
            throw ValidationException::withMessages(['kunci' => 'Teks bawaan dengan kunci ini tidak ada.']);
        }

        if ($input['kategori'] === 'template_narasi') {
            preg_match_all('/\{\w+\}/', $dasar->isi, $boleh);
            preg_match_all('/\{\w+\}/', $input['isi'], $pakai);
            $asing = array_unique(array_diff($pakai[0], $boleh[0]));

            if ($asing !== []) {
                throw ValidationException::withMessages(['isi' => 'Isian tidak dikenal untuk template ini: '.implode(', ', $asing).'.']);
            }
        }

        $teks = PotensiTeks::query()->withoutGlobalScope('unit')->firstOrNew([...$kunci, 'unit_id' => $input['unit_id']]);
        $before = $teks->exists ? $teks->only(['judul', 'isi', 'aktif']) : [];
        $teks->fill([
            'urut' => $dasar->urut, 'judul' => $input['judul'] ?? $dasar->judul, 'isi' => trim($input['isi']), 'aktif' => $input['aktif'] ?? true,
            'data' => isset($input['bidang']) ? [...($dasar->data ?? []), 'bidang' => $input['bidang']] : ($teks->data ?? $dasar->data),
        ])->save();

        return ActionResult::ok(data: ['teks_id' => $teks->id], subject: $teks, before: $before, after: $teks->only(['judul', 'isi', 'aktif']), message: 'Teks tersimpan. Narasi lama berubah setelah dihitung ulang.');
    }
}
