<?php

namespace App\Services\Pdf;

use setasign\Fpdi\Tcpdf\Fpdi as BaseFpdi;

/** FPDI (TCPDF) tanpa link tersembunyi "www.tcpdf.org" di halaman terakhir. */
class Fpdi extends BaseFpdi
{
    public function __construct(...$args)
    {
        parent::__construct(...$args);
        $this->tcpdflink = false;
    }
}
