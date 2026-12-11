@extends('errors.layout')
@section('code', '403')
@section('detail', $exception->getMessage())
