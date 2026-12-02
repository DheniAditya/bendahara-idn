<?php

namespace App\Support;

use DateTimeInterface;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Http;
use Throwable;

/**
 * Tanggal Hijriah dari internet (api.myquran.com, mengikuti kalender Hijriah Indonesia),
 * disimpan di cache per tanggal. Bila internet tidak tersedia, kembali ke perhitungan lokal (Hijriah).
 */
class HijriahOnline
{
    /** "21 Jumadil Akhir 1448 H" */
    public static function format(DateTimeInterface $t): string
    {
        return self::ambil($t)['teks'];
    }

    /** @return array{teks:string, online:bool, sumber:string} */
    public static function ambil(DateTimeInterface $t): array
    {
        $tgl = $t->format('Y-m-d');
        $lokal = ['teks' => Hijriah::format($t), 'online' => false, 'sumber' => 'perhitungan lokal'];
        $url = config('bendahara.hijriah.online_url');
        if (! $url) {
            return $lokal;
        }

        try {
            $hasil = Cache::get("hijriah:{$tgl}");
            if ($hasil === null && Cache::has('hijriah:gagal')) {
                return $lokal; // baru saja gagal: jangan membuat halaman lambat dengan mencoba terus
            }
            if ($hasil === null) {
                $res = Http::timeout(4)->acceptJson()->get(str_replace('{tanggal}', $tgl, $url));
                $num = $res->ok() ? $res->json('data.num') : null;
                if (! is_array($num) || count($num) < 7 || ! isset(Hijriah::BULAN[(int) $num[5]])) {
                    Cache::put('hijriah:gagal', true, now()->addMinutes(30));

                    return $lokal;
                }
                $hasil = ['d' => (int) $num[4], 'm' => (int) $num[5], 'y' => (int) $num[6]];
                Cache::put("hijriah:{$tgl}", $hasil, now()->addDays(60));
            }

            return [
                'teks' => $hasil['d'].' '.Hijriah::BULAN[$hasil['m']].' '.$hasil['y'].' H',
                'online' => true,
                'sumber' => parse_url($url, PHP_URL_HOST) ?: 'internet',
            ];
        } catch (Throwable $e) {
            report($e);
            try {
                Cache::put('hijriah:gagal', true, now()->addMinutes(30)); // coba lagi 30 menit kemudian
            } catch (Throwable) {
            }

            return $lokal;
        }
    }
}
