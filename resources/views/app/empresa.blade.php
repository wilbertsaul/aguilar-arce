@extends('layouts.app')

@section('title', $empresa->nombreVisible().' · BYT SOLUTION')

@section('content')
    <x-app-marco :cuenta="$cuenta">
        <livewire:empresas.configurar :empresa="$empresa" />
    </x-app-marco>
@endsection
