<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Presentation\ComponentsGallery\Gallery;
use App\Services\Presentation\ComponentsGallery\GalleryContext;
use Illuminate\Http\Request;
use Illuminate\View\View;

/** Admin-only showcase of every shared Blade component. All the work happens in App\Services\Presentation\ComponentsGallery. */
class ComponentsGalleryController extends Controller
{
    public function __invoke(Request $request): View
    {
        return view('components-gallery.index', [
            'sections' => Gallery::sections(GalleryContext::fromRequest($request)),
        ]);
    }
}
