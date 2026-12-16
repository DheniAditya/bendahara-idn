<?php

namespace Tests\Unit;

use App\Http\Controllers\ReimburseController;
use App\Services\Reimburse\NotaReader;
use App\Services\Tunjangan\TunjanganForm;
use PHPUnit\Framework\TestCase;

class TunjanganReimburseTest extends TestCase
{
    public function test_nama_tanpa_gelar(): void
    {
        $this->assertSame('Anta Alaka', TunjanganForm::tanpaGelar('Anta Alaka, S.Pd., M.Pd.'));
        $this->assertSame('Abdul Rohim Al Aqil', TunjanganForm::tanpaGelar('Abdul Rohim Al Aqil, S.Ag.'));
        $this->assertSame('Lalu Elyas', TunjanganForm::tanpaGelar('LALU ELYAS'));
        $this->assertSame('Fernando Yudha', TunjanganForm::tanpaGelar('dr. Fernando Yudha'));
        $this->assertSame('Hariyanto', TunjanganForm::tanpaGelar(' ( Hariyanto ) '));
    }

    public function test_perihal_dan_rupiah_tunjangan(): void
    {
        $this->assertSame('Tunjangan Pernikahan a.n Muhammad Farhan Mubarak', TunjanganForm::perihal('Pernikahan', 'Muhammad Farhan Mubarak'));
        $this->assertSame(1750000, TunjanganForm::rupiah('Rp. 1.750.000'));
        $this->assertSame(1000000, TunjanganForm::rupiah('Rp1.000.000'));
        $this->assertSame(112000, TunjanganForm::rupiah('RP 112.000'));
        $this->assertSame(170000, TunjanganForm::rupiah('IDR 170,000.00'));
        $this->assertSame(0, TunjanganForm::rupiah('RP'));
    }

    public function test_angka_nota(): void
    {
        $this->assertSame(1250000, NotaReader::angka('1.250.000'));
        $this->assertSame(1250000, NotaReader::angka('1,250,000.00'));
        $this->assertSame(170000, NotaReader::angka('170.000,00'));
        $this->assertSame(15000, NotaReader::angka('15.000'));
    }

    public function test_perihal_reimburse(): void
    {
        $this->assertSame('Reimburse Pembelian Vitamin C', ReimburseController::perihal('pembelian vitamin c'));
        $this->assertSame('Reimburse Pengurusan Perizinan Sekolah', ReimburseController::perihal('Reimburse Pengurusan Perizinan Sekolah'));
        $this->assertSame('Reimburse Service Laptop', ReimburseController::perihal('  Service   Laptop '));
    }

    public function test_perihal_nota_tagihan_tanpa_kata_reimburse(): void
    {
        $this->assertSame('Tagihan Laundry Desember', ReimburseController::perihalTagihan('tagihan laundry desember'));
        $this->assertSame('Service AC Asrama', ReimburseController::perihalTagihan('Reimburse  Service AC Asrama'));
        $this->assertSame('Invoice PT IDN Edu Wisata', ReimburseController::perihalTagihan(' Invoice PT IDN Edu Wisata '));
    }

    public function test_link_lampiran(): void
    {
        $l = \App\Support\Lampiran::bacaLink("Nota Shopee | https://drive.google.com/file/d/abc/view\n\nhttps://docs.google.com/spreadsheets/d/xyz\nFoto barang https://example.com/foto.jpg.");
        $this->assertSame([
            ['url' => 'https://drive.google.com/file/d/abc/view', 'name' => 'Nota Shopee'],
            ['url' => 'https://docs.google.com/spreadsheets/d/xyz', 'name' => 'Google Dokumen'],
            ['url' => 'https://example.com/foto.jpg', 'name' => 'Foto barang'],
        ], $l);
        $this->assertTrue(\App\Support\Lampiran::adalahLink($l[0]));
        $this->assertFalse(\App\Support\Lampiran::adalahLink(['path' => 'a.pdf', 'name' => 'a.pdf']));
    }
}
