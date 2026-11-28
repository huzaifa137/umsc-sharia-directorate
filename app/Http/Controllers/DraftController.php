<?php

namespace App\Http\Controllers;

use App\Services\AccessControl;

/**
 * "My drafts": unfinished Nikah, Divorce, Inheritance and Guardianship forms.
 * Drafts are kept in the officer's browser (localStorage, per officer), so this page only
 * works out which forms the officer may open; the list itself is drawn by public/js/umsc-drafts-page.js.
 */
class DraftController extends Controller
{
    public function index()
    {
        $forms = collect([
            'nikah' => ['title' => 'Nikah', 'icon' => 'bx-heart-circle', 'url' => route('landing.nikah'), 'perm' => 'nikah.create'],
            'divorce' => ['title' => 'Divorce', 'icon' => 'bx-unlink', 'url' => route('divorce.application'), 'perm' => 'divorce.create'],
            'inheritance' => ['title' => 'Inheritance', 'icon' => 'bx-landscape', 'url' => route('inheritance.application'), 'perm' => 'inheritance.create'],
            'convert' => ['title' => 'Converts', 'icon' => 'bx-user-plus', 'url' => route('convert.application'), 'perm' => 'convert.create'],
            'guardianship' => ['title' => 'Guardianship', 'icon' => 'bx-shield-quarter', 'url' => route('guardianship.application'), 'perm' => 'guardianship.create'],
        ])->filter(fn ($form) => AccessControl::can($form['perm']))->all();

        return view('drafts.index', ['forms' => $forms]);
    }
}
