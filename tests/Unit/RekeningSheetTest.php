<?php

namespace Tests\Unit;

use App\Support\RekeningSheet;
use PHPUnit\Framework\TestCase;

/** Nama dan nomor di bawah ini rekaan. */
class RekeningSheetTest extends TestCase
{
    public function test_urai_berbagai_gaya_tulis(): void
    {
        $budi = ['bank' => 'BSI', 'nomor' => '7000000001', 'nama' => 'Budi Santoso'];
        foreach ([
            'BSI a.n Budi Santoso 7000000001', 'BSI a/n Budi Santoso  7000000001 ', 'BSI 7000000001 Budi Santoso\\',
            'BSI a/n Nama : BUDI SANTOSO No. Rekening : 7000000001', '7000000001 BSI a.n Budi Santoso', 'BSI - Budi Santoso 7000000001',
            'BSI /n Budi Santoso 7000000001', 'BSI/n Nama : Budi Santoso No. Rekening : 7000000001', "(BSI) 7000000001\ta.n\tBudi Santoso",
            'BSI a.n. / Budi Santoso 7000000001', 'No. Rekening : BSI a.n Budi Santoso 7000000001', 'Rek BSI 7000000001 a.n. Budi Santoso',
            'BSI 7000000001 an Budi Santoso', 'BSI7000000001 a.n Budi Santoso', 'BSI a/n Budi Santoso 700 000 0001',
        ] as $teks) {
            $this->assertSame($budi, RekeningSheet::urai($teks), $teks);
        }
        $this->assertSame(['bank' => 'BCA', 'nomor' => '5000000002', 'nama' => 'IDN Maju PT'], RekeningSheet::urai('BANK BCA (014) 5000000002 A/N IDN MAJU PT'));
        $this->assertSame('Yayasan Contoh (PSB)', RekeningSheet::urai('BSI a/n Yayasan Contoh (PSB) 7000000003')['nama']);
        $this->assertNull(RekeningSheet::urai('tunai'));
    }

    public function test_kumpulkan_unik_dan_salah_ketik(): void
    {
        $h = RekeningSheet::kumpulkan([
            'BSI a.n Budi Santoso 7000000001', 'BSI BUDI SANTOSO 7000000001', '', '7000000001 BUDI SANTOSO',
            'BSI a.n Budi Santoso 70000000011', 'BRI a.n Budi Santoso 600000000000009', '8000000005 Tanpa Bank', 'tunai',
        ]);
        $this->assertSame([['BRI', '600000000000009', 1], ['BSI', '7000000001', 3]], $this->ringkas($h['rekening']));
        $this->assertCount(3, $h['dilewati']);
    }

    private function ringkas(array $r): array
    {
        $r = array_map(fn ($x) => [$x['bank'], $x['nomor'], $x['jumlah']], $r);
        sort($r);

        return $r;
    }
}
