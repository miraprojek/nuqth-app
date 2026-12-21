<?php

namespace App\Filament\Resources\BankSoal;

use App\Actions\Cbt\UnggahGambarSoal;
use App\Enums\JenisSoal;
use App\Enums\ModeSkor;
use App\Filament\Support\Aksi;
use App\Models\BankSoal;
use App\Models\Soal;
use App\Models\SoalGambar;
use App\Support\Cbt\ButirSoal;
use App\Support\Cbt\HtmlSoal;
use App\Support\Cbt\KataKunci;
use Closure;
use Filament\Forms\Components\Repeater;
use Filament\Forms\Components\RichEditor;
use Filament\Forms\Components\Select;
use Filament\Forms\Components\Textarea;
use Filament\Forms\Components\TextInput;
use Filament\Forms\Components\Toggle;
use Filament\Schemas\Components\Component;
use Filament\Schemas\Components\Grid;
use Filament\Schemas\Components\Utilities\Get;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;

/** Isian satu soal CBT dan terjemahannya dari/ke bentuk JSON yang diterima SimpanSoalBank. */
final class IsianSoal
{
    private const HURUF = 'ABCDEF';

    /** @return list<Component> */
    public static function skema(BankSoal $bank): array
    {
        $tipe = fn (Get $get): ?JenisSoal => $get('jenis') instanceof JenisSoal ? $get('jenis') : JenisSoal::tryFrom((string) $get('jenis'));
        $adalah = fn (JenisSoal ...$j): Closure => fn (Get $get): bool => in_array($tipe($get), $j, true);
        $arab = ['dir' => 'auto', 'class' => 'nq-teks-soal'];

        return [
            Grid::make(['default' => 2, 'md' => 5])->schema([
                Select::make('jenis')->label('Tipe soal')->live()->required()->default(JenisSoal::Pg->value)
                    ->options(array_column(array_map(fn (JenisSoal $j): array => [$j->value, $j->getLabel()], ButirSoal::TIPE), 1, 0))
                    ->columnSpan(['default' => 2, 'md' => 1]),
                TextInput::make('bobot')->label('Bobot')->numeric()->minValue(0.01)->maxValue(100)->step(0.01)->placeholder(fn (Get $get): string => $tipe($get) === JenisSoal::Esai ? '5' : '1'),
                Select::make('mode_skor')->label('Penskoran')->options(ModeSkor::class)->default(ModeSkor::Parsial->value)->visible($adalah(JenisSoal::PgKompleks, JenisSoal::Bs, JenisSoal::Menjodohkan)),
                Select::make('level_kognitif')->label('Level')->options(['C1' => 'C1 Mengingat', 'C2' => 'C2 Memahami', 'C3' => 'C3 Menerapkan', 'C4' => 'C4 Menganalisis', 'C5' => 'C5 Mengevaluasi', 'C6' => 'C6 Mencipta']),
                Select::make('arah_teks')->label('Arah teks')->options(['auto' => 'Otomatis', 'rtl' => 'Kanan ke kiri (Arab)', 'ltr' => 'Kiri ke kanan'])->default('auto')->selectablePlaceholder(false),
            ]),
            self::editor('pertanyaan', 'Pertanyaan', $bank)->required()->helperText('Teks Arab otomatis kanan ke kiri. Rumus: $x^2$ atau $$\\frac{a}{b}$$.'),
            Repeater::make('pilihan')->label('Opsi (tandai kuncinya)')->visible($adalah(JenisSoal::Pg, JenisSoal::PgKompleks))
                ->schema([
                    self::editor('t', 'Opsi', $bank)->hiddenLabel()->required()->columnSpan(['default' => 1, 'md' => 5]),
                    Toggle::make('benar')->label('Kunci')->inline(false),
                ])
                ->columns(['default' => 1, 'md' => 6])->minItems(2)->maxItems(6)->defaultItems(4)->reorderable()->addActionLabel('Tambah opsi'),
            Repeater::make('pernyataan')->label('Pernyataan')->visible($adalah(JenisSoal::Bs))
                ->schema([
                    Textarea::make('t')->label('Pernyataan')->hiddenLabel()->required()->rows(2)->maxLength(2000)->extraInputAttributes($arab)->columnSpan(['default' => 1, 'md' => 4]),
                    Select::make('nilai')->label('Kunci')->hiddenLabel()->options(['B' => 'Benar', 'S' => 'Salah'])->required()->placeholder('Kunci'),
                ])
                ->columns(['default' => 1, 'md' => 5])->minItems(1)->maxItems(20)->defaultItems(3)->reorderable()->addActionLabel('Tambah pernyataan'),
            Repeater::make('pasangan')->label('Pasangan premis dan jawaban')->visible($adalah(JenisSoal::Menjodohkan))
                ->schema([
                    Textarea::make('kiri')->label('Premis')->required()->rows(2)->maxLength(2000)->extraInputAttributes($arab),
                    Textarea::make('kanan')->label('Jawaban')->required()->rows(2)->maxLength(2000)->extraInputAttributes($arab),
                ])
                ->columns(2)->minItems(2)->maxItems(10)->defaultItems(3)->reorderable()->addActionLabel('Tambah pasangan')
                ->helperText('Urutan jawaban selalu diacak saat ujian.'),
            Repeater::make('pengecoh')->label('Jawaban pengecoh (opsional)')->visible($adalah(JenisSoal::Menjodohkan))
                ->schema([Textarea::make('t')->label('Pengecoh')->hiddenLabel()->rows(1)->required()->maxLength(2000)->extraInputAttributes($arab)])
                ->defaultItems(0)->maxItems(10)->reorderable(false)->addActionLabel('Tambah pengecoh'),
            Grid::make(['default' => 1, 'md' => 2])->visible($adalah(JenisSoal::Esai))->schema([
                self::editor('rubrik', 'Rubrik penilaian', $bank),
                Textarea::make('kata_kunci')->label('Kata kunci (saran skor otomatis)')->rows(4)->maxLength(2000)->placeholder("sabar|kesabaran=2\nempati")
                    ->extraInputAttributes($arab)
                    ->helperText('Satu per baris atau pisahkan dengan ;. Sinonim memakai |, bobot memakai =. Harakat diabaikan.'),
            ]),
            self::editor('pembahasan', 'Pembahasan (opsional)', $bank),
        ];
    }

    private static function editor(string $nama, string $label, BankSoal $bank): RichEditor
    {
        return RichEditor::make($nama)->label($label)
            ->toolbarButtons([['bold', 'italic', 'underline', 'subscript', 'superscript'], ['bulletList', 'orderedList', 'table', 'attachFiles'], ['undo', 'redo']])
            ->extraAttributes(['class' => 'nq-teks-soal'])
            ->fileAttachmentsAcceptedFileTypes(['image/jpeg', 'image/png', 'image/webp'])->fileAttachmentsMaxSize(5120)
            ->saveUploadedFileAttachmentUsing(fn (TemporaryUploadedFile $file): string => (string) Aksi::modal(app(UnggahGambarSoal::class), ['bank_soal_id' => $bank->id, 'berkas_gambar' => $file])->data['id'])
            ->getFileAttachmentUrlUsing(fn (mixed $file): ?string => is_numeric($file) ? SoalGambar::url((int) $file) : null);
    }

    /**
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function keButir(array $data): array
    {
        $jenis = $data['jenis'] instanceof JenisSoal ? $data['jenis'] : JenisSoal::from((string) $data['jenis']);
        $isi = fn (string $kunci): array => array_values((array) ($data[$kunci] ?? []));
        [$opsi, $kunci] = match ($jenis) {
            JenisSoal::Pg, JenisSoal::PgKompleks => self::pilihan($isi('pilihan')),
            JenisSoal::Bs => self::pernyataan($isi('pernyataan')),
            JenisSoal::Menjodohkan => self::pasangan($isi('pasangan'), $isi('pengecoh')),
            default => [null, ['rubrik' => (string) ($data['rubrik'] ?? ''), 'kata_kunci' => (string) ($data['kata_kunci'] ?? '')]],
        };

        return [
            ...Aksi::polos(array_intersect_key($data, array_flip(['bobot', 'mode_skor', 'level_kognitif', 'arah_teks', 'pembahasan']))),
            'jenis' => $jenis->value, 'pertanyaan' => (string) ($data['pertanyaan'] ?? ''), 'opsi_json' => $opsi, 'kunci_json' => $kunci,
        ];
    }

    /** @return array<string, mixed> */
    public static function dariSoal(Soal $s): array
    {
        $opsi = (array) $s->opsi_json;
        $kunci = (array) $s->kunci_json;
        $khusus = match ($s->jenis) {
            JenisSoal::Pg, JenisSoal::PgKompleks => ['pilihan' => array_map(fn (array $o): array => ['t' => $o['t'], 'benar' => in_array($o['k'], $kunci, true)], $opsi)],
            JenisSoal::Bs => ['pernyataan' => array_map(fn (array $o): array => ['t' => HtmlSoal::keTeks($o['t']), 'nilai' => $kunci[$o['k']] ?? null], $opsi)],
            JenisSoal::Menjodohkan => self::isianPasangan($opsi, $kunci),
            default => ['rubrik' => $kunci['rubrik'] ?? '', 'kata_kunci' => str_replace('; ', "\n", KataKunci::tulis($kunci['kata_kunci'] ?? []))],
        };

        return [
            'jenis' => $s->jenis->value, 'bobot' => (float) $s->bobot, 'mode_skor' => $s->mode_skor->value, 'level_kognitif' => $s->level_kognitif,
            'arah_teks' => $s->arah_teks, 'pertanyaan' => $s->pertanyaan, 'pembahasan' => $s->pembahasan, ...$khusus,
        ];
    }

    /**
     * @param  list<array<string, mixed>>  $pilihan
     * @return array{0: list<array{k: string, t: string}>, 1: list<string>}
     */
    private static function pilihan(array $pilihan): array
    {
        [$opsi, $kunci] = [[], []];

        foreach ($pilihan as $i => $o) {
            $huruf = self::HURUF[$i] ?? (string) $i;
            $opsi[] = ['k' => $huruf, 't' => (string) ($o['t'] ?? '')];

            if ($o['benar'] ?? false) {
                $kunci[] = $huruf;
            }
        }

        return [$opsi, $kunci];
    }

    /**
     * @param  list<array<string, mixed>>  $pernyataan
     * @return array{0: list<array{k: string, t: string}>, 1: array<int, string>}
     */
    private static function pernyataan(array $pernyataan): array
    {
        [$opsi, $kunci] = [[], []];

        foreach ($pernyataan as $i => $o) {
            $opsi[] = ['k' => (string) ($i + 1), 't' => HtmlSoal::dariTeks($o['t'] ?? '')];
            $kunci[$i + 1] = (string) ($o['nilai'] ?? '');
        }

        return [$opsi, $kunci];
    }

    /**
     * @param  list<array<string, mixed>>  $pasangan
     * @param  list<array<string, mixed>>  $pengecoh
     * @return array{0: array{kiri: list<array{k: string, t: string}>, kanan: list<array{k: string, t: string}>}, 1: array<int, string>}
     */
    private static function pasangan(array $pasangan, array $pengecoh): array
    {
        [$kiri, $kanan, $kunci] = [[], [], []];

        foreach ($pasangan as $i => $p) {
            $kiri[] = ['k' => (string) ($i + 1), 't' => HtmlSoal::dariTeks($p['kiri'] ?? '')];
            $kanan[] = ['k' => "j{$i}", 't' => HtmlSoal::dariTeks($p['kanan'] ?? '')];
            $kunci[$i + 1] = "j{$i}";
        }

        foreach ($pengecoh as $i => $p) {
            $kanan[] = ['k' => "p{$i}", 't' => HtmlSoal::dariTeks($p['t'] ?? '')];
        }

        return [['kiri' => $kiri, 'kanan' => $kanan], $kunci];
    }

    /**
     * @param  array<int|string, mixed>  $opsi
     * @param  array<int|string, mixed>  $kunci
     * @return array{pasangan: list<array{kiri: string, kanan: string}>, pengecoh: list<array{t: string}>}
     */
    private static function isianPasangan(array $opsi, array $kunci): array
    {
        $kanan = [];

        foreach ($opsi['kanan'] as $o) {
            $kanan[$o['k']] = HtmlSoal::keTeks($o['t']);
        }

        $pasangan = [];

        foreach ($opsi['kiri'] as $o) {
            $pasangan[] = ['kiri' => HtmlSoal::keTeks($o['t']), 'kanan' => $kanan[$kunci[$o['k']] ?? ''] ?? ''];
        }

        return ['pasangan' => $pasangan, 'pengecoh' => array_values(array_map(fn (string $t): array => ['t' => $t], array_diff_key($kanan, array_flip($kunci))))];
    }
}
