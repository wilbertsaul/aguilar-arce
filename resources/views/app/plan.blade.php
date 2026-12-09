@extends('layouts.app')

@section('title', 'Plan y pagos · BYT SOLUTION')

@section('content')
    <x-app-marco :cuenta="$cuenta">
        <livewire:cuenta.plan-pagos :cuenta="$cuenta" />
    </x-app-marco>
@endsection
