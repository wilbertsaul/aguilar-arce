@extends('layouts.app')

@section('title', 'Inicio · BYT SOLUTION')

@section('content')
    <x-app-marco :cuenta="$cuenta">
        <livewire:cuenta.resumen :cuenta="$cuenta" />
    </x-app-marco>
@endsection
