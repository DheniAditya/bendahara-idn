<?php

namespace App\Http\Controllers;

use App\Services\Beranda\Antrean;
use Illuminate\Http\Request;
use Illuminate\View\View;

class DashboardController extends Controller
{
    public function index(Request $request, Antrean $antrean): View
    {
        $filter = Antrean::filter($request->query('status'));

        return view('dashboard', [
            'terbaru' => $antrean->query($filter)->latest()->limit(10)->get(),
            'filter' => $filter,
        ]);
    }
}
