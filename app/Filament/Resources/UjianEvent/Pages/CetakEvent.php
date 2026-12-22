<?php

namespace App\Filament\Resources\UjianEvent\Pages;

use App\Actions\Ujian\CatatCetakUjian;
use App\Enums\ModaUjian;
use App\Filament\Resources\UjianEvent\UjianEventResource;
use App\Filament\Support\Aksi;
use App\Models\UjianLisanMajelis;
use App\Support\Dokumen\DokumenUjian;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;
use Livewire\Attributes\Url;

/**
 * Pusat cetak event ujian (Tahap 12C-2, D-162): satu katalog tabel, kartu/label, surat, dan blangko. Unduhan dibuka
 * di tab baru lewat rute ujian.cetak, yang memeriksa izin dan mencatat audit.
 */
class CetakEvent extends Page
{
    use HalamanEvent;

    protected static string $resource = UjianEventResource::class;

    protected string $view = 'filament.pages.ujian.cetak';

    protected static ?string $navigationLabel = 'Pusat cetak';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedPrinter;

    #[Url]
    public ?int $kelas = null;

    #[Url]
    public ?int $majelis = null;

    #[Url]
    public ?string $tanggal = null;

    #[Url]
    public int $perHalaman = 4;

    protected static function modaHalaman(): array
    {
        return ModaUjian::cases();
    }

    protected function getViewData(): array
    {
        $event = $this->event();
        $katalog = array_filter(DokumenUjian::katalog($event), fn (array $k, string $jenis): bool => ($izin = CatatCetakUjian::IZIN[$jenis] ?? null) === null || Aksi::bisa($izin), ARRAY_FILTER_USE_BOTH);
        $rincian = array_filter(['kelas_id' => $this->kelas, 'majelis_id' => $this->majelis, 'tanggal' => $this->tanggal, 'per_halaman' => $this->perHalaman]);

        return [
            'grup' => collect($katalog)->map(fn (array $k, string $jenis): array => ['jenis' => $jenis, 'judul' => $k[0], 'grup' => $k[1], 'format' => $k[3],
                'url' => fn (string $f): string => route('filament.admin.ujian.cetak', ['ujianEvent' => $event->id, 'jenis' => $jenis, 'format' => $f, ...$rincian])])->groupBy('grup'),
            'daftarKelas' => $event->kelas()->orderBy('nama')->pluck('nama', 'kelas.id'),
            'daftarMajelis' => UjianLisanMajelis::query()->where('ujian_event_id', $event->id)->with(['pos:id,kode', 'kelompok:id,nama'])->orderBy('mulai')->get()
                ->mapWithKeys(fn (UjianLisanMajelis $m): array => [$m->id => "{$m->pos->kode} · {$m->kelompok->nama} · {$m->tanggal->translatedFormat('d M')}"]),
            'daftarHari' => collect(range(0, (int) $event->tanggal_mulai->diffInDays($event->tanggal_selesai)))->mapWithKeys(fn (int $i): array => [
                $event->tanggal_mulai->copy()->addDays($i)->toDateString() => $event->tanggal_mulai->copy()->addDays($i)->translatedFormat('D d M')]),
            'lisan' => $event->moda_utama !== ModaUjian::Tulis,
            'tulis' => $event->moda_utama !== ModaUjian::Lisan,
        ];
    }
}
