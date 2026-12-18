<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use App\Services\Activity\Timeline;
use App\Services\Presentation\ComponentsGallery\Gallery;
use App\Services\Presentation\ComponentsGallery\GalleryContext;
use Illuminate\Http\Request;
use Illuminate\View\View;

class ComponentsGalleryController extends Controller
{
    public function __invoke(Request $request, Timeline $timeline): View
    {
        return view('components-gallery.index', [
            'sections' => Gallery::sections(GalleryContext::fromRequest($request, $timeline)),
        ]);
    }
}
