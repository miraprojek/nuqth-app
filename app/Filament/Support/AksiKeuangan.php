<?php

namespace App\Filament\Support;

use App\Accounting\Pembatalan;
use App\Accounting\Rupiah;
use App\Actions\Keuangan\AjukanPembatalan;
use Closure;
use Filament\Actions\Action;
use Filament\Forms\Components\Textarea;
use Filament\Support\Icons\Heroicon;
use Filament\Tables\Columns\TextColumn;
use Illuminate\Contracts\View\View;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Arr;
use Illuminate\Validation\ValidationException;

/**
 * Aksi Filament bersama modul keuangan. Logika tetap di Action; di sini hanya tampilan & ringkasan dampak.
 */
final class AksiKeuangan
{
    /**
     * Tombol "Ajukan pembatalan" (void) dengan modal ringkasan dampak (SPEC §9 butir 3, §15A).
     * Pembatalan baru berlaku setelah disetujui pengguna lain (pemisahan tugas).
     *
     * @template TModel of Model
     *
     * @param  (Closure(TModel): bool)|null  $boleh  syarat tambahan agar tombol tampil
     */
    public static function ajukanVoid(string $tipe, ?Closure $boleh = null, string $label = 'Ajukan pembatalan'): Action
    {
        return Action::make('ajukanVoid')->label($label)->icon(Heroicon::OutlinedArrowUturnLeft)->color('danger')
            ->visible(fn (Model $record): bool => Aksi::bisa('pembatalan.ajukan') && ($boleh === null || $boleh($record)))
            ->modalHeading('Ajukan pembatalan (void)')
            ->modalDescription('Transaksi terposting tidak pernah diedit. Pembatalan membuat jurnal pembalik setelah disetujui pejabat lain.')
            ->modalContent(fn (Model $record): View => self::dampakVoid($tipe, $record))
            ->schema([
                Textarea::make('alasan')->label('Alasan pembatalan')->rows(3)->required()->minLength(10)->maxLength(500)
                    ->helperText('Tulis penyebab yang jelas; alasan ikut tercatat di jurnal pembalik dan audit.'),
            ])
            ->modalSubmitActionLabel('Ajukan pembatalan')
            ->action(fn (Model $record, array $data) => Aksi::modal(app(AjukanPembatalan::class), [
                'subjek_type' => $tipe, 'subjek_id' => $record->getKey(), 'alasan' => $data['alasan'],
            ]));
    }

    public static function dampakVoid(string $tipe, Model $record): View
    {
        try {
            $info = app(Pembatalan::class)->periksa($tipe, $record);
        } catch (ValidationException $e) {
            return view('filament.keuangan.dampak', ['galat' => implode(' ', Arr::flatten($e->errors()))]);
        }

        return view('filament.keuangan.dampak', [
            'ringkasan' => [['Transaksi', $info['ringkasan']], ['Nominal', Rupiah::format($info['nominal']), true]],
            'dampak' => [...$info['dampak'], 'Pengajuan masuk antrean persetujuan; belum ada perubahan sampai disetujui.'],
        ]);
    }

    /** Teks rupiah untuk kolom tabel (null → tanda pisah). */
    public static function rp(mixed $nilai): string
    {
        return $nilai === null ? '—' : Rupiah::format((int) $nilai);
    }

    /** Kolom rupiah: format Rp1.250.000, rata kanan, angka tabular (SPEC §15A). */
    public static function kolomRupiah(string $nama, string $label): TextColumn
    {
        return TextColumn::make($nama)->label($label)->alignEnd()
            ->formatStateUsing(fn (mixed $state): string => self::rp($state))
            ->extraAttributes(['class' => 'nq-ku-uang']);
    }
}
