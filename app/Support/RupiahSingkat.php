<?php

namespace App\Support;

// Format angka rupiah dalam bentuk singkat untuk label opsi select
// agar daftar kas/sumber dana mudah dibaca tanpa angka panjang.
class RupiahSingkat
{
    public static function format(int|float|null $nilai): string
    {
        $nilai = (float) ($nilai ?? 0);
        $negatif = $nilai < 0;
        $nilai = abs($nilai);

        $hasil = match (true) {
            $nilai >= 1_000_000_000 => static::potong($nilai / 1_000_000_000).'M',
            $nilai >= 1_000_000 => static::potong($nilai / 1_000_000).'jt',
            $nilai >= 1_000 => static::potong($nilai / 1_000).'k',
            default => static::potong($nilai),
        };

        return ($negatif ? '-Rp' : 'Rp').$hasil;
    }

    // Buang desimal bila bulat, sisakan maksimal satu desimal tanpa nol menggantung.
    private static function potong(float $angka): string
    {
        $bulat = round($angka, 1);

        return $bulat == (int) $bulat ? (string) (int) $bulat : number_format($bulat, 1, ',', '');
    }
}
