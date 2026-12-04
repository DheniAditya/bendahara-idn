<?php

namespace Tests\Unit;

use App\Services\Pengajuan\NomorPengajuanCalculator;
use App\Services\Pengajuan\RkaCalculator;
use App\Services\Pengajuan\RkaTab;
use App\Support\Rupiah;
use App\Support\TanggalIndonesia;
use App\Support\Terbilang;
use App\Services\Pengajuan\FormPengajuanAnalyzer;
use PHPUnit\Framework\TestCase;

class LogikaPengajuanTest extends TestCase
{
    public function test_terbilang(): void
    {
        $this->assertSame('Dua Puluh Tiga Juta Lima Ratus Enam Puluh Empat Ribu Rupiah', Terbilang::rupiah(23564000));
        $this->assertSame('Satu Juta Empat Ratus Dua Puluh Ribu Rupiah', Terbilang::rupiah(1420000));
        $this->assertSame('Seribu Seratus Sebelas Rupiah', Terbilang::rupiah(1111));
        $this->assertSame('Sebelas Ribu Rupiah', Terbilang::rupiah(11000));
        $this->assertSame('Seratus Ribu Rupiah', Terbilang::rupiah(100000));
        $this->assertSame('Nol Rupiah', Terbilang::rupiah(0));
    }

    public function test_rupiah(): void
    {
        $this->assertSame('Rp1.420.000', Rupiah::format(1420000));
        $this->assertSame('-Rp5.000', Rupiah::format(-5000));
        $this->assertSame(1420000, Rupiah::parse('Rp1.420.000'));
        $this->assertSame(1420000, Rupiah::parse('Rp1.420.000,00'));
        $this->assertSame(-5000, Rupiah::parse('-Rp5.000'));
        $this->assertSame(25000000, Rupiah::parse(25000000.0));
        $this->assertSame(0, Rupiah::parse(''));
    }

    public function test_nomor_berikutnya_dan_duplikat(): void
    {
        $values = [
            ['HARI/TANGGAL', 'NOMOR', 'PERIHAL', 'Pengaju', 'Rekening', 'Nominal', 'Sumber', 'LPJ'],
            ['Senin, 23 November 2026', 'FPA/SLO/2026/0671', 'Biaya Makan 16 - 22 November 2026', 'X', 'BCA a.n IDN EDU WISATA PT 5726259221', 'Rp23.564.000', 'SPP'],
            ['Senin, 23 November 2026', 'FPA/SLO/2026/0673', 'Insentif', 'Y', 'BSI a.n Deni Aditya Warman 7202954884', 'Rp1.000.000', 'SPP'],
            ['Senin, 23 November 2026', 'FPA/SLO/2026/0672', 'Lain', 'Z', 'BSI a.n A 1', 'Rp1', 'SPP'],
            ['', '', '', 'rumus'],
        ];
        $a = NomorPengajuanCalculator::analyze($values, 'biaya makan 16 - 22  November 2026', '(014) 5726259221', 23564000, 'FPA/SLO/2026/');
        $this->assertSame('FPA/SLO/2026/0674', $a['nomor']);
        $this->assertSame(5, $a['row']);
        $this->assertSame([['row' => 2, 'nomor' => 'FPA/SLO/2026/0671']], $a['duplikat']);
        $this->assertSame([], $a['nomor_ganda']);
    }

    private function tabNovember(): RkaTab
    {
        // Susunan tab November: baris 1 judul, baris 2 header, Jumlah = I, slot I = O/P/Q, slot II = R/S/T
        $h = ['Tanggal', 'Kode Anggaran', 'Nama Kegiatan', 'Kategori', 'Detail', 'Volume', 'Satuan', 'Harga', 'Jumlah', 'Nama Akun',
            'Pemilik', 'Pelaksana', 'Pencairan', 'Sumber Dana', 'No Pengajuan', 'Nominal Pengajuan', 'Sisa', 'No Pengajuan II', 'Nominal Pengajuan II', 'Sisa II'];
        $row = fn ($kode, $nama, $detail, $jumlah, $no1 = '', $nom1 = '', $no2 = '', $nom2 = '') => [
            '', $kode, $nama, 'Operasional', $detail, 1, 'pekan', $jumlah, $jumlah, 'Akun', '', '', '', 'SPP', $no1, $nom1, '', $no2, $nom2, '',
        ];

        return RkaTab::fromValues('November', [
            ['RKA November 2026'],
            $h,
            $row('RKA/IDN-SLO/2026/XI/041', 'Biaya Makan', 'Pekan 3 November', 25000000),
            $row('RKA/IDN-SLO/2026/XI/050', 'Lomba', 'Transport', 10000000, 'FPA/SLO/2026/0600', 1000000),
            $row('', '', 'Konsumsi', 10000000),
            $row('RKA/IDN-SLO/2026/XI/060', 'Token', 'Meteran A', 500000, 'FPA/SLO/2026/0601', 300000, 'FPA/SLO/2026/0602', 200000),
        ]);
    }

    public function test_rka_header_dan_kode_gabungan(): void
    {
        $tab = $this->tabNovember();
        $this->assertSame(2, $tab->headerRow);
        $this->assertTrue($tab->isWritable());
        $this->assertSame('I', $tab->letter('jumlah'));
        $this->assertSame('O', $tab->letter('no1'));
        $this->assertSame('S', $tab->letter('nom2'));
        // Baris 5 (kode di-merge) ikut kode XI/050
        $this->assertCount(2, $tab->rowsForKode('RKA/IDN-SLO/2026/XI/050'));
    }

    public function test_rka_slot_pertama_satu_baris(): void
    {
        $p = RkaCalculator::plan($this->tabNovember(), 'RKA/IDN-SLO/2026/XI/041', 3, 23564000, 'FPA/SLO/2026/0674');
        $this->assertTrue($p['ok']);
        $this->assertSame(25000000, $p['pagu']);
        $this->assertSame(0, $p['terpakai']);
        $this->assertSame(1436000, $p['sisa']);
        $this->assertSame('sesuai', $p['status']);
        $this->assertSame(['O3' => 'FPA/SLO/2026/0674', 'P3' => 23564000, 'Q3' => '=I3-P3'], $p['cells']);
    }

    public function test_rka_gabungan_dengan_pemakaian_sebelumnya(): void
    {
        $p = RkaCalculator::plan($this->tabNovember(), 'RKA/IDN-SLO/2026/XI/050', null, 2000000, 'FPA/SLO/2026/0675');
        $this->assertSame(20000000, $p['pagu']);
        $this->assertSame(1000000, $p['terpakai']);
        $this->assertSame(17000000, $p['sisa']);
        $this->assertSame('II', $p['slot']);
        $this->assertSame(['R4' => 'FPA/SLO/2026/0675', 'S4' => 2000000, 'T4' => '=SUM(I4:I5)-P4-S4'], $p['cells']);
    }

    public function test_rka_baris_pilihan_tetap_hitung_seluruh_kode(): void
    {
        // Ditulis di baris 5, tetapi Pagu & Terpakai tetap seluruh kode XI/050.
        $p = RkaCalculator::plan($this->tabNovember(), 'RKA/IDN-SLO/2026/XI/050', 5, 9500000, 'N');
        $this->assertSame(20000000, $p['pagu']);
        $this->assertSame(1000000, $p['terpakai']);
        $this->assertSame(9500000, $p['sisa']);
        $this->assertSame(['O5' => 'N', 'P5' => 9500000, 'Q5' => '=SUM(I4:I5)-P4-P5'], $p['cells']);
    }

    public function test_rka_slot_dua_satu_baris_dan_melebihi(): void
    {
        $tab = RkaTab::fromValues('November', [
            ['Kode Anggaran', 'Jumlah', 'No Pengajuan', 'Nominal Pengajuan', 'Sisa', 'No Pengajuan II', 'Nominal Pengajuan II', 'Sisa II'],
            ['RKA/X/1', 1000000, 'FPA/1', 600000, '', '', '', ''],
        ]);
        $p = RkaCalculator::plan($tab, 'RKA/X/1', null, 500000, 'N');
        $this->assertSame(['F2' => 'N', 'G2' => 500000, 'H2' => '=E2-G2'], $p['cells']);
        $this->assertSame(-100000, $p['sisa']);
        $this->assertSame('melebihi', $p['status']);
    }

    public function test_rka_penuh(): void
    {
        $p = RkaCalculator::plan($this->tabNovember(), 'RKA/IDN-SLO/2026/XI/060', null, 100000, 'N');
        $this->assertFalse($p['ok']);
        $this->assertSame(500000, $p['terpakai']);
        $this->assertStringContainsString('sudah terisi', $p['error']);
    }

    public function test_rka_cari(): void
    {
        $hasil = $this->tabNovember()->search('biaya makan pekan 3');
        $this->assertSame('RKA/IDN-SLO/2026/XI/041', $hasil[0]['kode']);
    }

    public function test_baca_tanggal_form(): void
    {
        $this->assertSame('2026-11-25', TanggalIndonesia::parse('Rabu, 25 November 2026')?->format('Y-m-d'));
        $this->assertSame('2026-11-04', TanggalIndonesia::parse('Wednesday, 04 November 2026')?->format('Y-m-d'));
        $this->assertSame('2026-11-06', TanggalIndonesia::parse('06-Nov-26')?->format('Y-m-d'));
        $this->assertSame('2026-08-17', TanggalIndonesia::parse('17 Agustus 2026')?->format('Y-m-d'));
        $this->assertSame('2026-11-25', TanggalIndonesia::parse('25/11/2026')?->format('Y-m-d'));
        $this->assertSame(null, TanggalIndonesia::parse('#NAME?'));
    }

    public function test_baca_sumber_dana_dan_angka(): void
    {
        $this->assertSame('SPP', FormPengajuanAnalyzer::sumberDana('Sumber Dana: SPP Bulanan'));
        $this->assertSame('Daftar Ulang', FormPengajuanAnalyzer::sumberDana('Sumber Dana:  DU'));
        $this->assertSame('Titipan', FormPengajuanAnalyzer::sumberDana('Titipan'));
        $this->assertSame(null, FormPengajuanAnalyzer::sumberDana('Sumber Dana:'));
        $this->assertSame(1.5, FormPengajuanAnalyzer::angka('1,5'));
        $this->assertSame(100.0, FormPengajuanAnalyzer::angka('100'));
        $this->assertSame(3000000, Rupiah::parse('Rp3,000,000'));
    }

    public function test_rka_per_kode_beberapa_baris(): void
    {
        $h = ['Tanggal', 'Kode Anggaran', 'Nama Kegiatan/Program', 'Kategori', 'Detail Kebutuhan', 'Volume', ' Satuan ', ' Harga ', ' Jumlah ', ' Sumber Dana ',
            'No Pengajuan', 'Nominal Pengajuan', 'Sisa', 'No Pengajuan II', 'Nominal Pengajuan II', 'Sisa II'];
        $v = [$h];
        foreach ([['Coffe Mix', 114000, 'FPA/SLO/2026/0700', 100000], ['Gula Pasir', 54000, '', 0], ['Kapal api', 115000, '', 0], ['Susu Putih', 54000, '', 0]] as [$d, $j, $no, $nom]) {
            $v[] = ['x', 'RKA/IDN-SLO/2026/XII/007', 'Konsumsi Infrastruktur', 'Hajiyat', $d, 1, '', $j, $j, 'SPP', $no, $nom ?: ''];
        }
        $tab = \App\Services\Pengajuan\RkaTab::fromValues('Desember', $v);
        $plan = \App\Services\Pengajuan\RkaCalculator::plan($tab, 'RKA/IDN-SLO/2026/XII/007', null, 200000, 'FPA/SLO/2026/0701');

        $this->assertTrue($plan['ok']);
        $this->assertSame(337000, $plan['pagu']);      // jumlah 4 baris
        $this->assertSame(100000, $plan['terpakai']);  // pengajuan lain di kode yang sama
        $this->assertSame(37000, $plan['sisa']);
        // Slot kosong pertama kode ini: slot II baris pertama
        $this->assertSame('II', $plan['slot']);
        $this->assertSame('=SUM(I2:I5)-L2-O2', $plan['cells']['P2']);
    }
}
