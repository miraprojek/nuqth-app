<?php

namespace App\Filament\Resources\UjianEvent\Pages;

use App\Actions\Ujian\CatatAmplop;
use App\Actions\Ujian\SiapkanAmplop;
use App\Enums\KejadianAmplop;
use App\Enums\ModaUjian;
use App\Filament\Resources\UjianEvent\UjianEventResource;
use App\Filament\Support\Aksi;
use App\Models\UjianAmplop;
use Filament\Actions\Action;
use Filament\Forms\Components\TextInput;
use Filament\Resources\Pages\Page;
use Filament\Support\Icons\Heroicon;

/**
 * Naskah soal & amplop event (Tahap 12C-2, D-153/D-154): status per jadwal, telaah, penggandaan, dan rantai amplop.
 */
class NaskahEvent extends Page
{
    use AksiNaskah;
    use HalamanEvent;

    protected static string $resource = UjianEventResource::class;

    protected string $view = 'filament.pages.ujian.naskah';

    protected static ?string $navigationLabel = 'Naskah';

    protected static string|\BackedEnum|null $navigationIcon = Heroicon::OutlinedDocumentText;

    protected static function modaHalaman(): array
    {
        return [ModaUjian::Tulis, ModaUjian::Campuran];
    }

    protected static function izinHalaman(): string
    {
        return 'ujian_naskah.view';
    }

    protected function getHeaderActions(): array
    {
        return [
            Action::make('amplop')->label('Siapkan amplop')->icon(Heroicon::OutlinedEnvelope)
                ->visible(fn (): bool => $this->terbuka('ujian_naskah.gandakan') || $this->terbuka())
                ->requiresConfirmation()->modalDescription('Satu amplop berkode QR per jadwal × ruang berisi peserta. Amplop yang sudah diambil tidak diubah.')
                ->action(fn () => $this->kerjakan(app(SiapkanAmplop::class))),
        ];
    }

    public function catatAmplopAction(): Action
    {
        return Action::make('catatAmplop')
            ->modalHeading(fn (array $arguments): string => 'Amplop: '.(($b = $this->berikut($arguments)) === null ? '' : $b->getLabel()))
            ->schema(fn (array $arguments): array => in_array($this->berikut($arguments), [KejadianAmplop::Dikembalikan, KejadianAmplop::Diterima], true)
                ? [TextInput::make('jumlah_ljk')->label('Jumlah LJK')->numeric()->required()->minValue(0), TextInput::make('catatan')->label('Catatan')->maxLength(200)]
                : [TextInput::make('catatan')->label('Catatan')->maxLength(200)])
            ->action(fn (array $data, array $arguments) => Aksi::modal(app(CatatAmplop::class), [
                'ujian_amplop_id' => (int) $arguments['id'], 'kejadian' => $this->berikut($arguments)?->value, ...Aksi::polos($data),
            ]));
    }

    /** @param  array<string, mixed>  $arguments */
    private function berikut(array $arguments): ?KejadianAmplop
    {
        return UjianAmplop::query()->find((int) ($arguments['id'] ?? 0))?->posisi->berikut();
    }

    /** @return array<string, mixed> */
    protected function getViewData(): array
    {
        $event = $this->event();

        return [
            'jadwal' => $event->jadwalTulis()->with(['mapel', 'naskah.pembuat.user', 'naskah.penelaah.user'])->orderBy('mulai')->get(),
            'amplop' => UjianAmplop::query()->whereIn('ujian_tulis_jadwal_id', $event->jadwalTulis()->select('id'))->with(['jadwal.mapel', 'ruangSesi.ruang', 'log' => fn ($q) => $q->latest('pada')])
                ->get()->sortBy(fn (UjianAmplop $a): string => $a->jadwal->mulai->format('YmdHi').'|'.$a->ruangSesi->ruang->nama)->values(),
            'bolehAmplop' => $this->terbuka('ujian_naskah.gandakan') || $this->terbuka(),
        ];
    }
}
