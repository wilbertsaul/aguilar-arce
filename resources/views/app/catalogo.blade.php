@extends('layouts.app')

@section('title', $titulo.' · BYT SOLUTION')

@section('content')
    <x-app-marco :cuenta="$cuenta">
        @livewire($componente)
    </x-app-marco>
@endsection
