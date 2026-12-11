@extends('layouts.app')
@section('title', __('components_gallery.page.title'))
@section('crumb', __('components_gallery.page.crumb'))
@section('content')
@php($pageDir = app()->getLocale() === 'ar' ? 'rtl' : 'ltr')
<div x-data="{ dir: 'auto', pageDir: @js($pageDir) }" id="components-gallery" class="space-y-6">
    <x-page-header :title="__('components_gallery.page.title')" :subtitle="__('components_gallery.page.subtitle')">
        <span class="inline-flex items-center rounded-full bg-gray-100 px-3 py-1 text-xs text-gray-600">{{ __('components_gallery.page.count', ['count' => count($sections)]) }}</span>
    </x-page-header>

    <p class="text-sm text-gray-500">{{ __('components_gallery.page.sample_notice') }}</p>

    <section class="card flex flex-wrap items-center justify-between gap-3" aria-label="{{ __('components_gallery.page.toc') }}">
        <nav class="flex flex-wrap gap-2" aria-label="{{ __('components_gallery.page.toc') }}">
            @foreach ($sections as $section)
                <a href="#c-{{ $section['key'] }}" dir="ltr" class="rounded-full border border-gray-200 bg-white px-3 py-1 text-xs font-medium text-brand-900 hover:bg-lime-soft">{{ $section['title'] }}</a>
            @endforeach
        </nav>
        <div class="flex flex-wrap items-center gap-2 text-sm">
            <span class="text-gray-600">{{ __('components_gallery.page.direction') }}</span>
            <div class="flex overflow-hidden rounded-lg border border-gray-200 text-xs font-semibold" role="group" aria-label="{{ __('components_gallery.page.direction') }}">
                @foreach (['auto' => 'dir_auto', 'rtl' => 'dir_rtl', 'ltr' => 'dir_ltr'] as $value => $label)
                    <button type="button" @click="dir = '{{ $value }}'" :class="dir === '{{ $value }}' ? 'bg-brand-900 text-white' : 'bg-white text-gray-600 hover:bg-gray-50'" class="px-3 py-1.5">{{ __('components_gallery.page.'.$label) }}</button>
                @endforeach
            </div>
        </div>
    </section>

    @foreach ($sections as $section)
        <section id="c-{{ $section['key'] }}" class="card space-y-5 scroll-mt-20">
            <header class="space-y-2">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="card-title mb-0" dir="ltr"><code>{{ $section['title'] }}</code></h2>
                    <a href="#components-gallery" class="text-xs text-gray-500 hover:underline">{{ __('components_gallery.page.back_to_top') }}</a>
                </div>
                <p class="text-sm text-gray-600">{{ $section['summary'] }}</p>
                <div>
                    <h3 class="text-xs font-semibold uppercase text-gray-500">{{ __('components_gallery.page.props') }}</h3>
                    <ul class="mt-1 list-disc space-y-0.5 ps-5 text-sm text-gray-700">
                        @foreach ($section['props'] as $prop)<li>{{ $prop }}</li>@endforeach
                    </ul>
                </div>
            </header>

            <div class="space-y-2">
                <h3 class="text-sm font-bold text-brand-900">1. {{ __('components_gallery.page.usage') }}</h3>
                @include('components-gallery.code', ['code' => $section['usage'], 'prelude' => null])
            </div>

            <div class="space-y-2">
                <h3 class="text-sm font-bold text-brand-900">2. {{ __('components_gallery.page.empty') }}</h3>
                @include('components-gallery.demo', ['demo' => $section['empty']])
            </div>

            <div class="space-y-3">
                <h3 class="text-sm font-bold text-brand-900">3. {{ __('components_gallery.page.data') }}</h3>
                @foreach ($section['data'] as $demo)
                    @include('components-gallery.demo', ['demo' => $demo])
                @endforeach
            </div>
        </section>
    @endforeach
</div>
@endsection
