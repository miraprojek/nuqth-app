{{-- Pesan internal: daftar percakapan (kiri) + isi percakapan (kanan). Mobile: satu kolom bergantian. --}}
<x-filament-panels::page>
    <div class="grid min-h-[60vh] grid-cols-1 overflow-hidden rounded-xl border border-gray-200 bg-white md:grid-cols-[18rem_1fr]">
        <aside @class(['border-gray-200 md:border-e', 'hidden md:block' => $aktif !== null])>
            @forelse ($daftar as $t)
                @php($terakhir = $t->pesan->first())
                @php($saya = $t->anggota->firstWhere('user_id', $uid))
                @php($baru = $terakhir && $terakhir->user_id !== $uid && ($saya?->terakhir_dibaca === null || $t->terakhir_pada?->gt($saya->terakhir_dibaca)))
                <button type="button" wire:click="pilih({{ $t->id }})" wire:key="t-{{ $t->id }}"
                        @class(['flex w-full items-start gap-3 border-b border-gray-100 px-4 py-3 text-start transition-colors duration-150 hover:bg-gray-50',
                                'bg-gray-50' => $aktif?->id === $t->id])>
                    <x-filament::icon :icon="$t->jenis === 'pribadi' ? 'heroicon-o-user' : 'heroicon-o-user-group'" class="mt-0.5 size-5 shrink-0 text-gray-400" />
                    <span class="min-w-0 flex-1">
                        <span class="flex items-center justify-between gap-2">
                            <span @class(['truncate', 'font-semibold' => $baru])>{{ \App\Filament\Pages\Pesan::judulThread($t, $uid) }}</span>
                            <span class="shrink-0 text-xs text-gray-500">{{ $t->terakhir_pada?->diffForHumans(short: true) }}</span>
                        </span>
                        <span class="block truncate text-sm text-gray-500">
                            @if ($baru)<span class="me-1" style="color: var(--nuqth-primary)">● baru</span>@endif
                            {{ $terakhir ? ($terakhir->disembunyikan ? 'Pesan disembunyikan moderator' : $terakhir->isi) : 'Belum ada pesan' }}
                        </span>
                    </span>
                </button>
            @empty
                <div class="p-6">
                    <x-nq.empty-state judul="Belum ada percakapan">Mulai percakapan baru dengan tombol di kanan atas.</x-nq.empty-state>
                </div>
            @endforelse
        </aside>

        <section @class(['flex min-h-[60vh] flex-col', 'hidden md:flex' => $aktif === null])>
            @if ($aktif === null)
                <div class="m-auto p-6 text-sm text-gray-500">Pilih percakapan di sebelah kiri.</div>
            @else
                <header class="flex items-center gap-3 border-b border-gray-200 px-4 py-3">
                    <button type="button" wire:click="$set('threadId', null)" class="md:hidden" aria-label="Kembali ke daftar">
                        <x-filament::icon icon="heroicon-o-arrow-left" class="size-5" />
                    </button>
                    <div class="min-w-0">
                        <p class="truncate font-semibold">{{ \App\Filament\Pages\Pesan::judulThread($aktif, $uid) }}</p>
                        <p class="text-xs text-gray-500">
                            {{ $aktif->jenis === 'pribadi' ? 'Percakapan pribadi' : $aktif->anggota->count().' anggota' }}
                            @if ($aktif->dikunci) · 🔒 hanya pengelola menulis @endif
                        </p>
                    </div>
                </header>

                <div class="flex-1 space-y-3 overflow-y-auto p-4" wire:poll.15s>
                    @forelse ($pesan as $p)
                        @php($milik = $p->user_id === $uid)
                        <div wire:key="p-{{ $p->id }}" @class(['flex', 'justify-end' => $milik])>
                            <div @class(['max-w-[80%] rounded-2xl px-3 py-2 text-sm', 'bg-gray-100' => ! $milik]) @style(['background: var(--nuqth-primary); color: #fff' => $milik])>
                                @unless ($milik || $aktif->jenis === 'pribadi')
                                    <p class="text-xs font-semibold opacity-80">{{ $p->pengirim?->name }}</p>
                                @endunless
                                @if ($p->disembunyikan)
                                    <p class="italic opacity-70">Pesan disembunyikan moderator.</p>
                                @else
                                    <p class="whitespace-pre-line break-words">{{ $p->isi }}</p>
                                @endif
                                <p class="mt-1 flex items-center justify-end gap-2 text-[11px] opacity-70">
                                    {{ $p->created_at?->format('d/m H:i') }}
                                    @unless ($milik || $p->disembunyikan)
                                        {{ ($this->laporAction)(['pesan' => $p->id]) }}
                                    @endunless
                                </p>
                            </div>
                        </div>
                    @empty
                        <p class="text-center text-sm text-gray-500">Belum ada pesan. Sapa dengan salam.</p>
                    @endforelse
                </div>

                @if ($bisaTulis)
                    <form wire:submit="kirim" class="flex items-end gap-2 border-t border-gray-200 p-3">
                        <label for="isi-pesan" class="sr-only">Tulis pesan</label>
                        <textarea id="isi-pesan" wire:model="isi" rows="2" maxlength="2000" required
                                  class="min-h-11 flex-1 resize-none rounded-lg border border-gray-300 px-3 py-2 text-sm"
                                  placeholder="Tulis pesan… (jam kirim {{ $jamKirim }})"></textarea>
                        <x-filament::button type="submit" icon="heroicon-o-paper-airplane" wire:loading.attr="disabled">Kirim</x-filament::button>
                    </form>
                @else
                    <p class="border-t border-gray-200 p-3 text-center text-sm text-gray-500">Grup ini hanya dapat ditulis pengelola.</p>
                @endif
            @endif
        </section>
    </div>
    <x-filament-actions::modals />
</x-filament-panels::page>
