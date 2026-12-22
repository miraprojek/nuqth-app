{{-- Identitas ringkas di kepala lembar nilai (ID). --}}
<x-pdf.identitas
    :kiri="[['Nama Santri', $b['santri']['nama']], ['NIS / NISN', $b['santri']['nis'].' / '.($b['santri']['nisn'] ?: '–')], ['Wali Kelas', $b['wali_kelas']['nama']]]"
    :kanan="[['Kelas / Rombel', $b['kelas']['nama']], ['Semester', $b['semester'].' ('.($b['semester'] === 1 ? 'Ganjil' : 'Genap').')'], ['Tahun Pelajaran', $b['tahun_ajaran']]]" />
