@extends('emails.layout', ['heading' => 'Resetare parolă iaAuto.ro', 'action' => 'Resetează parola', 'actionUrl' => $url])

@section('body')
    <p style="margin:0 0 12px">Ai cerut resetarea parolei pentru contul tău iaAuto.ro.</p>
    <p style="margin:0">Apasă pe butonul de mai jos pentru a seta o parolă nouă.</p>
@endsection

@section('after')
    <p><strong>Linkul de resetare este valabil 60 de minute.</strong> Dacă nu ai cerut resetarea parolei, poți ignora acest email.</p>
@endsection
