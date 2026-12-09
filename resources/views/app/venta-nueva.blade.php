@extends('layouts.app')

@section('title', 'Emitir comprobante · BYT SOLUTION')

@section('content')
    <x-app-marco :cuenta="$cuenta">
        <livewire:ventas.emitir :cuenta="$cuenta" />
    </x-app-marco>
@endsection
