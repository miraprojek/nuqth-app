<?php

namespace App\Support\Surat;

use App\Agent\Actor;
use App\Enums\JenisSurat;
use App\Enums\SifatSurat;
use App\Models\Disposisi;
use App\Models\SuratKeluar;
use App\Models\SuratMasuk;
use App\Support\AksesUnit;
use App\Support\Ekspor\SelAman;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\File;
use OpenSpout\Common\Entity\Row;
use OpenSpout\Writer\XLSX\Writer;

/** Excel agenda surat masuk/keluar di cakupan pengguna (D-229). Perihal dan pengirim surat rahasia tidak ditulis; semua sel lewat `SelAman`. */
final class EksporAgenda
{
    /** Path berkas sementara. */
    public static function buat(string $arah, Actor $actor): string
    {
        $path = storage_path('app/private/tmp/agenda-'.uniqid('', true).'.xlsx');
        File::ensureDirectoryExists(dirname($path));
        $w = new Writer;
        $w->openToFile($path);
        $tulis = fn (array $baris) => $w->addRow(Row::fromValues(SelAman::baris($baris)));
        $arah === 'masuk' ? self::masuk($tulis, $actor) : self::keluar($tulis, $actor);
        $w->close();

        return $path;
    }

    private static function masuk(callable $tulis, Actor $actor): void
    {
        $tulis(['Agenda', 'Diterima', 'Nomor Surat', 'Tanggal Surat', 'Pengirim', 'Perihal', 'Klasifikasi', 'Sifat', 'Status', 'Disposisi', 'Belum Selesai']);
        $ids = AksesUnit::ids($actor);
        $q = SuratMasuk::query()->withoutGlobalScope('unit')->with(['disposisi.kepada'])->when($ids !== null, fn (Builder $q) => $q->where(fn (Builder $q) => $q->whereNull('unit_id')->orWhereIn('unit_id', (array) $ids)));

        foreach (AksesSurat::saringRahasia($q, $actor)->orderBy('id')->lazyById(200) as $s) {
            $rahasia = $s->sifat === SifatSurat::Rahasia;
            $tulis([$s->nomor_agenda, $s->tanggal_terima->format('d/m/Y'), $rahasia ? '(rahasia)' : $s->nomor_surat, $s->tanggal_surat?->format('d/m/Y'), $rahasia ? '(rahasia)' : $s->pengirim, $rahasia ? '(rahasia)' : $s->perihal,
                $s->klasifikasi, $s->sifat->getLabel(), $s->status->getLabel(), $s->disposisi->map(fn (Disposisi $d): string => (string) $d->kepada?->name)->unique()->join(', '), $s->disposisi->whereNull('selesai_pada')->count()]);
        }
    }

    private static function keluar(callable $tulis, Actor $actor): void
    {
        $tulis(['Nomor', 'Tanggal', 'Jenis', 'Penerbit', 'Perihal', 'Kepada', 'Penandatangan', 'Status']);
        $resmi = AksesSurat::resmi($actor)->with(['unit', 'pegawai.user']);
        $umum = SuratKeluar::query()->with('unit')->where('jenis_surat', JenisSurat::Umum->value);

        foreach ([$resmi, ...($actor->can('surat.view') || $actor->can('surat.keluar') ? [$umum] : [])] as $q) {
            foreach ($q->whereNotNull('nomor')->orderBy('id')->lazyById(200) as $s) {
                $tulis([$s->nomor, $s->tanggal->format('d/m/Y'), $s->jenis_surat->getLabel(), $s->penerbit(), $s->data['isi']['tentang'] ?? $s->perihal, $s->jenis_surat === JenisSurat::Spa ? $s->pegawai?->nama() : $s->tujuan,
                    $s->penandatangan_nama, $s->status->getLabel()]);
            }
        }
    }
}
