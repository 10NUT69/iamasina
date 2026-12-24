@extends('emails.layout', ['heading' => 'Bine ai venit pe iaAuto.ro!', 'action' => 'Confirmă adresa de email', 'actionUrl' => $url])

@section('body')
    <p style="margin:0 0 12px">Confirmă adresa de email ca să afli când îți publicăm anunțurile și dacă le lipsesc fotografii.</p>
    <p style="margin:0">Poți publica și administra anunțuri chiar și înainte de confirmare.</p>
@endsection

@section('after')
    <p><strong>Linkul este valabil {{ $minutes }} de minute.</strong> Dacă ți se cere să te autentifici, folosește contul pentru care ai primit acest mesaj.</p>
    <p style="color:#526174;font-size:14px">Dacă nu ai solicitat confirmarea, poți ignora acest email.</p>
@endsection
