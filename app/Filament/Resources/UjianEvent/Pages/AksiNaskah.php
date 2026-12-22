<?php

namespace App\Filament\Resources\UjianEvent\Pages;

use App\Actions\Ujian\AturNaskah;
use App\Actions\Ujian\CatatPenggandaan;
use App\Actions\Ujian\KirimNaskah;
use App\Actions\Ujian\TelaahNaskah;
use App\Filament\Support\Aksi;
use App\Filament\Support\Pilihan;
use App\Models\UjianNaskah;
use App\Models\UjianTulisJadwal;
use App\Support\Ujian\AksesNaskah;
use Filament\Actions\Action;
use Filament\Forms\Components\DatePicker;
use Filament\Forms\Components\FileUpload;
use Filament\Forms\Components\Radio;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;

/**
 * Aksi naskah soal yang dipakai layar Naskah event dan Naskah saya (Tahap 12C-2, D-153). Setiap aksi dibuka dengan
 * argumen `jadwal`; otorisasi tetap di Action.
 */
trait AksiNaskah
{
    public function kirimNaskahAction(): Action
    {
        return Action::make('kirimNaskah')->modalHeading(fn (array $arguments): string => 'Kirim naskah · '.$this->judulJadwal($arguments))
            ->visible(fn (array $arguments): bool => ($j = $this->jadwalArg($arguments)) !== null && AksesNaskah::bolehSusun(Aksi::actor(), $j))
            ->schema([
                FileUpload::make('berkas')->label('Berkas naskah (PDF/DOCX)')->required()->disk(KirimNaskah::DISK)->directory(KirimNaskah::SEMENTARA)->visibility('private')
                    ->acceptedFileTypes(['application/pdf', 'application/vnd.openxmlformats-officedocument.wordprocessingml.document'])->maxSize(20480)
                    ->storeFileNamesIn('nama'),
                TextInput::make('halaman')->label('Jumlah halaman')->numeric()->minValue(1)->maxValue(200),
                Textarea::make('kunci_pg')->label('Kunci pilihan ganda (opsional)')->rows(2)->placeholder('1A 2C 3B …')
                    ->helperText('Disimpan terenkripsi; dipakai analisis butir. Tidak pernah tampil ke peserta.'),
                Textarea::make('catatan')->label('Catatan untuk penelaah')->rows(2)->maxLength(500),
            ])
            ->action(fn (array $data, array $arguments) => Aksi::modal(app(KirimNaskah::class), ['ujian_tulis_jadwal_id' => (int) $arguments['jadwal'], ...Aksi::polos($data)]));
    }

    public function aturNaskahAction(): Action
    {
        return Action::make('aturNaskah')->modalHeading(fn (array $arguments): string => 'Atur naskah · '.$this->judulJadwal($arguments))
            ->visible(fn (): bool => Aksi::bisa('ujian_event.kelola'))
            ->fillForm(fn (array $arguments): array => ($n = UjianNaskah::query()->where('ujian_tulis_jadwal_id', $arguments['jadwal'] ?? 0)->first()) === null ? []
                : ['pembuat_id' => $n->pembuat_id, 'penelaah_id' => $n->penelaah_id, 'tenggat' => $n->tenggat?->toDateString()])
            ->schema([
                Select::make('pembuat_id')->label('Penyusun')->searchable()->options(fn (): array => Pilihan::pegawai(false))->helperText('Kosong = pengampu mapel di rombel jadwal.'),
                Select::make('penelaah_id')->label('Penelaah')->searchable()->options(fn (): array => Pilihan::pegawai(false)),
                DatePicker::make('tenggat')->label('Tenggat kirim'),
            ])
            ->action(fn (array $data, array $arguments) => Aksi::modal(app(AturNaskah::class), ['ujian_tulis_jadwal_id' => (int) $arguments['jadwal'], ...Aksi::polos($data)]));
    }

    public function telaahNaskahAction(): Action
    {
        return Action::make('telaahNaskah')->modalHeading(fn (array $arguments): string => 'Telaah naskah · '.$this->judulJadwal($arguments))
            ->visible(fn (): bool => Aksi::bisa('ujian_naskah.telaah'))
            ->schema([
                Radio::make('keputusan')->label('Keputusan')->required()->live()
                    ->options(['review' => 'Mulai telaah', 'revisi' => 'Minta revisi', 'setujui' => 'Setujui']),
                Textarea::make('catatan')->label('Catatan')->rows(3)->maxLength(1000)->required(fn ($get): bool => $get('keputusan') === 'revisi'),
            ])
            ->action(fn (array $data, array $arguments) => Aksi::modal(app(TelaahNaskah::class), ['ujian_naskah_id' => $this->naskahId($arguments), ...Aksi::polos($data)]));
    }

    public function gandakanNaskahAction(): Action
    {
        return Action::make('gandakanNaskah')->modalHeading(fn (array $arguments): string => 'Catat penggandaan · '.$this->judulJadwal($arguments))
            ->visible(fn (): bool => Aksi::bisa('ujian_naskah.gandakan'))
            ->fillForm(fn (array $arguments): array => ($n = UjianNaskah::query()->with('jadwal')->find($this->naskahId($arguments))) === null ? []
                : ['jumlah_cetak' => $n->jumlah_cetak ?? CatatPenggandaan::jumlahBawaan($n)])
            ->schema([TextInput::make('jumlah_cetak')->label('Jumlah eksemplar')->numeric()->required()->minValue(1)->maxValue(5000)->helperText('Bawaan: peserta + 5 % cadangan.')])
            ->action(fn (array $data, array $arguments) => Aksi::modal(app(CatatPenggandaan::class), ['ujian_naskah_id' => $this->naskahId($arguments), ...Aksi::polos($data)]));
    }

    /** @param  array<string, mixed>  $arguments */
    private function jadwalArg(array $arguments): ?UjianTulisJadwal
    {
        return UjianTulisJadwal::query()->with('mapel')->find((int) ($arguments['jadwal'] ?? 0));
    }

    /** @param  array<string, mixed>  $arguments */
    private function judulJadwal(array $arguments): string
    {
        $j = $this->jadwalArg($arguments);

        return $j === null ? '' : "{$j->mapel->nama} tingkat {$j->tingkat}";
    }

    /** @param  array<string, mixed>  $arguments */
    private function naskahId(array $arguments): int
    {
        return (int) UjianNaskah::query()->where('ujian_tulis_jadwal_id', (int) ($arguments['jadwal'] ?? 0))->value('id');
    }
}
