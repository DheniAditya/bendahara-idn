<?php

namespace App\Http\Controllers;

use Illuminate\View\View;

class DashboardController extends Controller
{
    /** Beranda: kotak alat (daftar di config/alat.php). */
    public function index(): View
    {
        return view('dashboard');
    }
}
