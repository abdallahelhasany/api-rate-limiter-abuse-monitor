<?php

namespace App\Http\Controllers;

use App\Models\Plan;
use Illuminate\View\View;

class DocsController extends Controller
{
    public function index(): View
    {
        return view('docs', [
            'groups' => config('rate_limits.groups'),
            'plans' => Plan::query()->orderBy('id')->get(),
        ]);
    }
}
