<?php

namespace Tests\Unit;

use App\Http\Controllers\ReimburseController;
use App\Services\Reimburse\NotaParser;
use PHPUnit\Framework\TestCase;

/** Semua nota di bawah ini rekaan, meniru susunan teks nota sungguhan. */
class NotaParserTest extends TestCase
{
    private function cek(array $r, int $total, int $baris): void
    {
        $this->assertSame($total, $r['total']);
        $this->assertSame($total, NotaParser::jumlah($r['items']), 'jumlah rincian = total');
        $this->assertCount($baris, $r['items']);
    }

    public function test_shopee_dengan_ongkir_dan_diskon(): void
    {
        $r = NotaParser::urai(["Nama Penjual: Toko Contoh\nSubtotal Rp90.000\nTotal PembayaranRp95.500\nSubtotal Pesanan\tRp90.000\nSubtotal Pengiriman\tRp10.000\nBiaya Layanan\tRp1.500\nDiskon Voucher Shopee -Rp6.000\n"
            ."Nama Pembeli: Budi\nRincian Pesanan\nNo. Produk\tVariasi Harga ProdukKuantitasSubtotal\n1\nBuku Tulis Bergaris - isi 58 lembar\nBiru\nRp30.000 3 Rp90.000\nNota Pesanan\nPT Shopee International Indonesia\nEnd of receipt"]);
        $this->cek($r, 95500, 4);
        $this->assertSame(['Buku Tulis Bergaris', 3, 30000], [$r['items'][0]['jenis'], $r['items'][0]['volume'], $r['items'][0]['harga']]);
        $this->assertSame('Pembelian Buku Tulis Bergaris', $r['perihal']);
        $this->assertCount(1, NotaParser::ringkas($r['items']));
        $this->assertSame(95500, NotaParser::jumlah(NotaParser::ringkas($r['items'])));
    }

    public function test_lpj_kurang_dana(): void
    {
        $r = NotaParser::urai(["LEMBAR PERTANGGUNGJAWABAN ANGGARAN\nKegiatan Contoh\nNO KETERANGAN\tNOTA\tDEBIT (RP)\tKREDIT (RP)\n1 Anggaran\tTidak terlampir\t500.000\t—\n2 Konsumsi\tTerlampir\t—\t400.000\n"
            ."3 Cetak, tidak\nada nota\nTerlampir (2)\t—\t250.000\nTotal\t500.000\t650.000\nSALDO AKHIR\n-Rp 150.000\nHormat kami,\nBudi Santoso\nPenanggung Jawab\n"]);
        $this->cek($r, 150000, 3);
        $this->assertSame(['Kegiatan Contoh', 'Budi Santoso', -500000], [$r['perihal'], $r['atas_nama'], $r['items'][2]['harga']]);

        $r = NotaParser::urai(["LAPORAN PERTANGGUNGJAWABAN ANGGARAN\nRestok Contoh\nNo Keterangan\tBukti\tDebit Kredit Saldo\n1 Map\tTerlampir\t- 96.000 -96.000\n2 Lem\tTerlampir\t- 4.000 -100.000\nTotal Debit (dana masuk)\tRp0\n"]);
        $this->cek($r, 100000, 2);
    }

    public function test_struk_dan_invoice(): void
    {
        $r = NotaParser::urai(["TOKO CONTOH\n12/11/2026 kasir Ani\nMIE GORENG\n2 x 3.500 7.000\nAIR MINERAL 600ML 3 x 4.000 12.000\nTOTAL 19.000\nTUNAI 20.000\nKEMBALI 1.000"]);
        $this->cek($r, 19000, 2);

        $r = NotaParser::urai(["CV Contoh Laundry\nINVOICE\nNo Keterangan Qty Harga Jumlah\n1 Laundry santri 2.105 kg 10.000 21.050.000\n2 Setrika 10 pcs 5.000 50.000\nTotal Rp 21.100.000\nTransfer BSI 7000000001 a.n Budi Santoso"]);
        $this->cek($r, 21100000, 2);
        $this->assertSame(2105, $r['items'][0]['volume']);
        $this->assertSame(['bank' => 'BSI', 'rekening_nomor' => '7000000001', 'rekening_nama' => 'Budi Santoso'], $r['rekening']);
    }

    public function test_ocr_tulisan_tangan_kolom_terpisah(): void
    {
        $r = NotaParser::urai(["Banyaknya\n\nURAIAN\n\nHarga\n\nJumlah\n\nKERTAS A4\n\n45.000\n\n225.00\n\nSpidol\n\n10.00\n\n5\n\nHormat Kami\n\nJumlah Rp 280 ow"]);
        $this->cek($r, 280000, 3);
        $this->assertSame([5, 45000], [$r['items'][0]['volume'], $r['items'][0]['harga']]);
        $this->assertSame([5, 10000], [$r['items'][1]['volume'], $r['items'][1]['harga']]);
    }

    public function test_kosong_dan_nama_sama(): void
    {
        $this->assertSame(0, NotaParser::urai([''])['total']);
        $this->assertTrue(ReimburseController::namaSama('IDN Contoh Wisata PT', 'PT IDN Contoh Wisata'));
        $this->assertTrue(ReimburseController::namaSama('Hariyanto', 'HARIYANTO'));
        $this->assertFalse(ReimburseController::namaSama('Budi', 'Budi Santoso'));
    }
}
