@extends('layouts.app')

@section('title', 'Empresas · BYT SOLUTION')

@section('content')
    <x-app-marco :cuenta="$cuenta">
        <livewire:empresas.lista :cuenta="$cuenta" />
    </x-app-marco>
@endsection
