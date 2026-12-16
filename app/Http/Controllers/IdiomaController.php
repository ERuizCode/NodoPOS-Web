<?php

namespace App\Http\Controllers;

use App\Http\Requests\UpdateIdiomaRequest;
use Illuminate\Http\RedirectResponse;

class IdiomaController extends Controller
{
    public function __invoke(UpdateIdiomaRequest $request): RedirectResponse
    {
        $idioma = $request->validated('idioma');

        $request->user()?->update(['idioma' => $idioma]);
        $request->session()->put('idioma', $idioma);

        return back();
    }
}
