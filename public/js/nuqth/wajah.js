/*
 * NUQTH — pembantu kamera & wajah di browser (Fase 3B, D-040).
 * Embedding (descriptor 128 angka) dihitung DI BROWSER dengan face-api; yang dikirim ke server
 * hanya angka itu, bukan foto wajah. Dimuat hanya di layar yang memakai kamera.
 */
(function () {
    'use strict';

    let muatan = null;

    function muatSkrip(url) {
        return new Promise(function (ok, gagal) {
            if (window.faceapi) { ok(); return; }
            const s = document.createElement('script');
            s.src = url;
            s.onload = ok;
            s.onerror = function () { gagal(new Error('Gagal memuat pengenal wajah.')); };
            document.head.appendChild(s);
        });
    }

    const NqWajah = {
        /** Muat face-api + 3 model (detektor kecil, landmark kecil, pengenal). Sekali per halaman. */
        muat: function (urlSkrip, urlModel) {
            if (muatan) { return muatan; }
            muatan = muatSkrip(urlSkrip).then(function () {
                const f = window.faceapi;
                return Promise.all([
                    f.nets.tinyFaceDetector.loadFromUri(urlModel),
                    f.nets.faceLandmark68TinyNet.loadFromUri(urlModel),
                    f.nets.faceRecognitionNet.loadFromUri(urlModel),
                ]);
            }).catch(function (e) { muatan = null; throw e; });
            return muatan;
        },

        /** Nyalakan kamera depan ke elemen <video>. Mengembalikan MediaStream. */
        kamera: async function (video, arah) {
            if (!navigator.mediaDevices || !navigator.mediaDevices.getUserMedia) {
                throw new Error('Peramban ini tidak mendukung kamera. Gunakan Chrome/Safari terbaru lewat HTTPS.');
            }
            const aliran = await navigator.mediaDevices.getUserMedia({
                video: { facingMode: arah || 'user', width: { ideal: 640 }, height: { ideal: 480 } },
                audio: false,
            });
            video.srcObject = aliran;
            video.setAttribute('playsinline', '');
            video.muted = true;
            await video.play();
            return aliran;
        },

        berhenti: function (aliran) {
            if (aliran) { aliran.getTracks().forEach(function (t) { t.stop(); }); }
        },

        /**
         * Descriptor satu wajah paling jelas di video. Null bila tidak ada wajah / lebih dari satu wajah
         * berukuran mirip (hindari salah orang).
         * @returns {Promise<{deskriptor: number[], skor: number}|null>}
         */
        deskriptor: async function (video) {
            const f = window.faceapi;
            const opsi = new f.TinyFaceDetectorOptions({ inputSize: 320, scoreThreshold: 0.6 });
            const hasil = await f.detectAllFaces(video, opsi).withFaceLandmarks(true).withFaceDescriptors();
            if (!hasil || hasil.length === 0) { return null; }
            hasil.sort(function (a, b) { return b.detection.box.area - a.detection.box.area; });
            if (hasil.length > 1 && hasil[1].detection.box.area > hasil[0].detection.box.area * 0.6) { return null; }
            const terbaik = hasil[0];
            if (terbaik.detection.box.width < 90) { return null; } // terlalu jauh dari kamera
            return { deskriptor: Array.from(terbaik.descriptor).map(function (x) { return Math.round(x * 1e6) / 1e6; }), skor: terbaik.detection.score };
        },

        /** Bingkai video saat ini sebagai data URI JPEG kecil (hanya untuk foto BUKTI di luar geofence). */
        foto: function (video, lebar) {
            const w = lebar || 480;
            const h = Math.round(w * (video.videoHeight || 480) / (video.videoWidth || 640));
            const k = document.createElement('canvas');
            k.width = w; k.height = h;
            k.getContext('2d').drawImage(video, 0, 0, w, h);
            return k.toDataURL('image/jpeg', 0.7);
        },

        /** Posisi GPS sekali, akurasi tinggi. */
        lokasi: function () {
            return new Promise(function (ok, gagal) {
                if (!navigator.geolocation) { gagal(new Error('Peramban ini tidak mendukung lokasi.')); return; }
                navigator.geolocation.getCurrentPosition(function (p) {
                    ok({
                        lat: p.coords.latitude,
                        lng: p.coords.longitude,
                        akurasi: p.coords.accuracy,
                        // Sebagian WebView Android mengisi flag ini; peramban biasa tidak punya.
                        mocked: p.mocked === true || (p.coords && p.coords.mocked === true),
                    });
                }, function (e) {
                    gagal(new Error(e.code === 1 ? 'Izin lokasi ditolak. Aktifkan izin lokasi untuk situs ini.' : 'Lokasi tidak dapat dibaca. Coba di tempat terbuka.'));
                }, { enableHighAccuracy: true, timeout: 15000, maximumAge: 0 });
            });
        },
    };

    window.NqWajah = NqWajah;
})();
