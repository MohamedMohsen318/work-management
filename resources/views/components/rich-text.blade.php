@props(['value' => null, 'empty' => null])
{{-- The ONLY place a description is printed unescaped: App\Support\RichText::render() sanitises (allow-list) first. --}}
@php($html = \App\Support\RichText::render(is_string($value) ? $value : null))
<x-rich-styles />
<div {{ $attributes->class(['rich-text']) }}>{!! $html !== '' ? $html : e($empty ?? "\u{2014}") !!}</div>
