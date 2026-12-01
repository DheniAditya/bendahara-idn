<?php

namespace App\Services\Pdf;

use TCPDF as BaseTcpdf;

/** TCPDF tanpa link tersembunyi "www.tcpdf.org" di halaman terakhir. */
class Tcpdf extends BaseTcpdf
{
    public function __construct(...$args)
    {
        parent::__construct(...$args);
        $this->tcpdflink = false;
    }
}
