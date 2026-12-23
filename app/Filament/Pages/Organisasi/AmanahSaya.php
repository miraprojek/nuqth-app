<?php

namespace App\Filament\Pages\Organisasi;

use App\Actions\Mutu\KonfirmasiSop;
use App\Filament\Support\Aksi;
use App\Filament\Support\GrupNavigasi;
use App\Models\Pegawai;
use App\Models\PenugasanPengurus;
use App\Models\Sop;
use App\Models\SopKonfirmasi;
use App\Models\SopVersi;
use App\Queries\Organisasi\SopPegawai;
use BackedEnum;
use Filament\Actions\Action;
use Filament\Pages\Page;
use Filament\Support\Icons\Heroicon;
use UnitEnum;

/** Jabatan, tupoksi, dan SOP milik pegawai yang sedang masuk (D-222). Selalu dari akun sendiri; tidak ada parameter pegawai. */
class AmanahSaya extends Page
{
    protected static string|BackedEnum|null $navigationIcon = Heroicon::OutlinedBookmarkSquare;

    protected static string|UnitEnum|null $navigationGroup = GrupNavigasi::Sdm;

    protected static ?string $navigationLabel = 'Amanah & SOP Saya';

    protected static ?string $title = 'Amanah & SOP Saya';

    protected static ?string $slug = 'amanah-saya';

    protected static ?int $navigationSort = 2;

    protected string $view = 'filament.pages.organisasi.amanah-saya';

    public static function canAccess(): bool
    {
        return Aksi::bisa('organisasi.view') && SopPegawai::milik((int) auth()->id()) !== null;
    }

    private function pegawai(): Pegawai
    {
        return SopPegawai::milik((int) auth()->id()) ?? abort(403);
    }

    /** Versi berlaku dari SOP yang memang ditujukan untuk pegawai ini. */
    private function versi(int $sopId): SopVersi
    {
        $s = SopPegawai::untuk($this->pegawai())->findOrFail($sopId);

        return SopVersi::query()->with(['pengesah'])->where('sop_id', $s->id)->where('versi', $s->versi_berlaku)->firstOrFail()->setRelation('sop', $s);
    }

    public function bacaAction(): Action
    {
        $versi = fn (array $arguments): SopVersi => $this->versi((int) ($arguments['sop'] ?? 0));
        $sudah = fn (array $arguments): bool => SopKonfirmasi::query()->where('sop_versi_id', $versi($arguments)->id)->where('pegawai_id', $this->pegawai()->id)->exists();

        return Action::make('baca')->slideOver()->modalWidth('2xl')
            ->modalHeading(fn (array $arguments): string => $versi($arguments)->sop->judul)
            ->modalDescription(fn (array $arguments): string => $versi($arguments)->sop->kode.' · versi '.$versi($arguments)->versi)
            ->modalContent(fn (array $arguments) => view('filament.pages.organisasi.sop-baca', ['v' => $versi($arguments), 'sudah' => $sudah($arguments)]))
            ->modalSubmitAction(fn (Action $action, array $arguments): Action|false => $sudah($arguments) ? false : $action)
            ->modalSubmitActionLabel('Saya sudah membaca dan memahami')->modalCancelActionLabel('Tutup')
            // Yang dikonfirmasi adalah versi yang ditampilkan saat slide-over dibuka, bukan versi yang terbit setelahnya.
            ->action(fn (array $arguments) => Aksi::modal(app(KonfirmasiSop::class), ['sop_versi_id' => (int) ($arguments['versi'] ?? 0)]));
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $p = $this->pegawai();
        $belum = SopPegawai::belum($p)->pluck('id')->all();
        $sop = SopPegawai::untuk($p)->with('versi')->orderBy('kode')->get();

        return [
            'tugas' => PenugasanPengurus::query()->withoutGlobalScope('unit')->berlaku()->with(['jabatan.divisi', 'jabatan.atasan', 'masa.unit'])->where('pegawai_id', $p->id)->orderByDesc('is_utama')->orderBy('id')->get(),
            'sop' => $sop->map(fn (Sop $s): array => [
                'id' => $s->id, 'versi_id' => (int) $s->versi->firstWhere('versi', $s->versi_berlaku)?->id, 'kode' => $s->kode, 'judul' => $s->judul, 'versi' => $s->versi_berlaku, 'belum' => in_array($s->id, $belum, true),
            ])->sortByDesc('belum')->values()->all(),
            'belum' => count($belum),
        ];
    }
}
