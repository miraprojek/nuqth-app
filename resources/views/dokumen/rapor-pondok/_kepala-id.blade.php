{{-- Identitas ringkas di kepala lembar nilai (ID). $ketSemester opsional. --}}
<table class="identitas">
    <tr>
        <td class="l">Nama Santri</td><td class="t">:</td><td><strong>{{ $b['santri']['nama'] }}</strong></td>
        <td class="l">Kelas / Rombel</td><td class="t">:</td><td>{{ $b['kelas']['nama'] }}</td>
    </tr>
    <tr>
        <td class="l">NIS / NISN</td><td class="t">:</td><td class="nq-angka">{{ $b['santri']['nis'] }} / {{ $b['santri']['nisn'] ?? '–' }}</td>
        <td class="l">Semester</td><td class="t">:</td><td>{{ $ketSemester ?? ($b['semester'] === 1 ? 'Ganjil' : 'Genap') }}</td>
    </tr>
    <tr><td class="l">Tahun Pelajaran</td><td class="t">:</td><td>{{ $b['tahun_ajaran'] }}</td><td></td><td></td><td></td></tr>
</table>
