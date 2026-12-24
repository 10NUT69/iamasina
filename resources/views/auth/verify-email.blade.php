@extends('layouts.app')

@section('title', 'Confirmă adresa de email')
@section('content')
    <div class="mx-auto max-w-xl rounded-2xl bg-white p-6 text-gray-800 shadow-sm dark:bg-[#252525] dark:text-gray-200">
        <h1 class="text-xl font-bold">Confirmă adresa de email</h1>
        <p class="mt-3 break-words">Verifică mesajul primit la {{ auth()->user()->email }}. Poți publica și administra anunțuri și înainte de confirmare.</p>
        <form method="POST" action="{{ route('verification.send') }}" class="mt-4 flex flex-wrap gap-4">
            @csrf
            <button type="submit" class="font-bold underline">Retrimite emailul</button>
            <a href="{{ route('account.index', ['tab' => 'profil']) }}#editEmail" class="underline">Modifică adresa</a>
        </form>
        <a href="{{ route('account.index') }}"
           class="mt-4 inline-flex items-center justify-center rounded-xl border border-gray-300 px-4 py-2.5 text-sm font-bold hover:bg-gray-50 dark:border-gray-600 dark:hover:bg-[#333]">
            Confirm mai târziu
        </a>
    </div>
@endsection
