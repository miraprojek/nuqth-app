/*
 * Panel menu berkelompok (D-230): rel ikon + panel melayang di desktop, laci di HP. Dipakai filament/shell/sidebar.blade.php.
 * Buka/tutup sub-kelompok diingat di localStorage per pengguna; pencarian tidak pernah mengubah ingatan itu.
 */

const normal = (teks) => teks.toLowerCase().replace(/['’`]/g, '').replace(/\s+/g, ' ').trim();

function bacaIngatan(kunci) {
    try {
        const isi = JSON.parse(localStorage.getItem(kunci));
        return isi && typeof isi === 'object' && !Array.isArray(isi) ? isi : {};
    } catch {
        return {};
    }
}

export function daftarkanMenu(Alpine) {
    // Dipakai bersama oleh rel (sidebar) dan tab pil (topbar), dua komponen Livewire yang terpisah.
    Alpine.store('nqMenu', {
        terbuka: false,
        pilar: null,
        pemicu: null,
        alih(pilar, pemicu) {
            if (this.terbuka && this.pilar === pilar) {
                this.tutup();
                return;
            }
            this.pilar = pilar;
            this.pemicu = pemicu;
            this.terbuka = true;
        },
        tutup(kembalikanFokus = false) {
            this.terbuka = false;
            if (kembalikanFokus) {
                this.pemicu?.focus?.();
            }
            this.pemicu = null;
        },
        // Tab pil tetap tautan: Ctrl/Shift/klik-tengah membuka menu pertama pilar di tab baru.
        dariTab(event, pilar) {
            if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) {
                return;
            }
            event.preventDefault();
            this.alih(pilar, event.currentTarget);
        },
    });

    Alpine.data('nqMenu', ({ kunci, pilar, daftar }) => ({
        kueri: '',
        ingatan: bacaIngatan(kunci),
        // Buka/tutup sementara selama mencari; dibuang saat kata kunci berubah.
        sementara: {},
        hasilSub: {},
        hasilPilar: {},
        cocok: 0,

        init() {
            this.$store.nqMenu.terbuka = false;
            this.$store.nqMenu.pilar = pilar;
            this.$watch('kueri', () => this.saring());
            this.$watch('$store.nqMenu.terbuka', (buka) => {
                if (buka) {
                    this.siapkan(true);
                } else {
                    this.kueri = '';
                }
            });
            this.$watch('$store.nqMenu.pilar', () => {
                this.kueri = '';
                this.siapkan(this.$store.nqMenu.terbuka);
            });
            this.$watch('$store.sidebar.isOpenMobile', (buka) => {
                if (buka) {
                    this.siapkan(false);
                } else {
                    this.kueri = '';
                }
            });
        },

        get mencari() {
            return this.kueri.trim() !== '';
        },
        get judul() {
            return this.mencari ? 'Hasil pencarian menu' : daftar[this.$store.nqMenu.pilar]?.label;
        },
        get keterangan() {
            return this.mencari ? `${this.cocok} menu cocok` : `${daftar[this.$store.nqMenu.pilar]?.jumlah ?? 0} menu`;
        },
        get subPilar() {
            return Object.keys(daftar[this.$store.nqMenu.pilar]?.sub ?? {});
        },
        get semuaTerbuka() {
            return this.subPilar.every((s) => this.terbuka(s));
        },

        tampil(p) {
            return this.$store.nqMenu.pilar === p && (this.$store.nqMenu.terbuka || this.$store.sidebar.isMobile);
        },
        lihatPilar(p) {
            return this.mencari ? this.hasilPilar[p] === true : this.$store.nqMenu.pilar === p;
        },
        lihatSub(s) {
            return !this.mencari || this.hasilSub[s] === true;
        },
        lihatItem(el) {
            return !this.mencari || this.sesuai(el.dataset.nqItem);
        },
        terbuka(s) {
            if (this.mencari) {
                return this.sementara[s] ?? true;
            }
            return this.ingatan[s] ?? Object.values(daftar).some((p) => p.sub[s] === true);
        },

        sesuai(teks) {
            const isi = normal(teks);
            return normal(this.kueri).split(' ').every((kata) => isi.includes(kata));
        },
        saring() {
            this.sementara = {};
            const sub = {};
            const perPilar = {};
            let cocok = 0;
            if (this.mencari) {
                this.$root.querySelectorAll('[data-nq-item]').forEach((el) => {
                    if (this.sesuai(el.dataset.nqItem)) {
                        cocok++;
                        sub[el.closest('[data-nq-sub]').dataset.nqSub] = true;
                        perPilar[el.closest('[data-nq-pilar]').dataset.nqPilar] = true;
                    }
                });
            }
            this.hasilSub = sub;
            this.hasilPilar = perPilar;
            this.cocok = cocok;
            this.$refs.badan.scrollTop = 0;
        },

        alih(s) {
            if (this.mencari) {
                this.sementara[s] = !this.terbuka(s);
                return;
            }
            this.ingat({ [s]: !this.terbuka(s) });
        },
        semua() {
            const buka = !this.semuaTerbuka;
            this.ingat(Object.fromEntries(this.subPilar.map((s) => [s, buka])));
        },
        ingat(perubahan) {
            this.ingatan = { ...this.ingatan, ...perubahan };
            try {
                localStorage.setItem(kunci, JSON.stringify(this.ingatan));
            } catch {
                // Penyimpanan peramban penuh atau diblokir: tetap berlaku sampai halaman ditutup.
            }
        },

        pilih(p, tombol) {
            if (this.$store.sidebar.isMobile) {
                this.kueri = '';
                this.$store.nqMenu.pilar = p;
                return;
            }
            this.$store.nqMenu.alih(p, tombol);
        },
        siapkan(fokus) {
            this.$nextTick(() => {
                const badan = this.$refs.badan;
                const aktif = [...badan.querySelectorAll('[aria-current="page"]')].find((el) => el.offsetParent !== null);
                badan.scrollTop = 0;
                if (aktif) {
                    badan.scrollTop = aktif.getBoundingClientRect().top - badan.getBoundingClientRect().top - badan.clientHeight / 2;
                }
                if (fokus) {
                    this.$refs.cari.focus({ preventScroll: true });
                }
            });
        },
        tutup() {
            this.$store.nqMenu.tutup(true);
        },
        klikLuar(event) {
            if (this.$store.nqMenu.terbuka && !event.target.closest('.nq-tab-grup')) {
                this.$store.nqMenu.tutup();
            }
        },
        // preventDefault juga memberi tahu laci Filament bahwa Esc sudah dipakai.
        esc(event) {
            if (this.mencari) {
                event.preventDefault();
                this.kueri = '';
                this.$refs.cari.focus();
            } else if (this.$store.nqMenu.terbuka) {
                event.preventDefault();
                this.tutup();
            }
        },

        // Urut sesuai tampilan: saat mencari, pilar terpilih dipindah ke atas lewat CSS.
        baris() {
            return [...this.$refs.badan.querySelectorAll('[data-nq-baris]')]
                .filter((el) => el.offsetParent !== null)
                .map((el) => ({ el, kotak: el.getBoundingClientRect() }))
                .sort((a, b) => a.kotak.top - b.kotak.top || a.kotak.left - b.kotak.left)
                .map(({ el }) => el);
        },
        geser(arah) {
            const baris = this.baris();
            const kini = baris.indexOf(document.activeElement);
            if (kini === -1) {
                (arah > 0 ? baris[0] : null)?.focus();
            } else if (kini + arah < 0) {
                this.$refs.cari.focus();
            } else {
                baris[kini + arah]?.focus();
            }
        },
        ujung(event, posisi) {
            if (event.target === this.$refs.cari) {
                return;
            }
            event.preventDefault();
            this.baris().at(posisi)?.focus();
        },
        bukaPertama() {
            if (this.mencari) {
                this.baris().find((el) => el.matches('a'))?.click();
            }
        },
    }));
}
