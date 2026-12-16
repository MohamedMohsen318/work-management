<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Support\ComponentsGallery\Gallery;
use App\Support\ComponentsGallery\GalleryContext;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin-only showcase of every shared Blade component. All the work happens in App\Support\ComponentsGallery. */
class ComponentsGalleryController extends Controller
{
    public function __invoke(Request $request): View
    {
        return view('components-gallery.index', [
            'sections' => Gallery::sections(GalleryContext::fromRequest($request)),
        ]);
    }
}
