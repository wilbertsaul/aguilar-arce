@extends('layouts.app')

@section('title', 'Ventas · BYT SOLUTION')

@section('content')
    <x-app-marco :cuenta="$cuenta">
        <livewire:ventas.lista :cuenta="$cuenta" />
    </x-app-marco>
@endsection
