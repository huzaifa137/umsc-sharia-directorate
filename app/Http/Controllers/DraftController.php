<?php

namespace App\Http\Controllers;

use App\Services\AccessControl;

/**
 * "My drafts": unfinished Nikah, Divorce, Inheritance, Guardianship and Consultancy forms.
 * Drafts are kept in the officer's browser (localStorage, per officer), so this page only
 * works out which forms the officer may open; the list itself is drawn by public/js/umsc-drafts-page.js.
 */
class DraftController extends Controller
{
    public function index()
    {
        $forms = collect([
            'nikah' => ['title' => 'Nikah', 'icon' => 'bx-heart-circle', 'url' => route('landing.nikah'), 'color' => '#136a3b', 'perm' => 'nikah.create'],
            'divorce' => ['title' => 'Divorce', 'icon' => 'bx-unlink', 'url' => route('divorce.application'), 'color' => '#a8870a', 'perm' => 'divorce.create'],
            'inheritance' => ['title' => 'Inheritance', 'icon' => 'bx-landscape', 'url' => route('inheritance.application'), 'color' => '#2f7fa3', 'perm' => 'inheritance.create'],
            'convert' => ['title' => 'Converts', 'icon' => 'bx-user-plus', 'url' => route('convert.application'), 'color' => '#d9722b', 'perm' => 'convert.create'],
            'guardianship' => ['title' => 'Guardianship', 'icon' => 'bx-shield-quarter', 'url' => route('guardianship.application'), 'color' => '#8a5a9e', 'perm' => 'guardianship.create'],
            'consultancy' => ['title' => 'Consultancy', 'icon' => 'bx-conversation', 'url' => route('consultancy.create'), 'color' => '#5d6b62', 'perm' => 'consultancy.create'],
        ])->filter(fn ($form) => AccessControl::can($form['perm']))->all();

        return view('drafts.index', ['forms' => $forms]);
    }
}
