@extends('emails.layout', [
    'heading' => $user->name ? 'Bine ai venit, '.$user->name.'!' : 'Bine ai venit pe iaAuto.ro!',
    'hideGreeting' => true,
    'action' => 'Confirmă adresa de email',
    'actionUrl' => $url,
])

@section('body')
    <p style="margin:0">Hai să ne asigurăm că mesajele despre contul tău iaAuto.ro ajung la tine.</p>
@endsection

@section('after')
    <p style="font-size:14px"><strong>Linkul este valabil {{ $minutes }} de minute.</strong> Dacă ți se cere să te autentifici, folosește contul pentru care ai primit acest mesaj.</p>
    <div style="margin:20px 0;padding:16px 18px;background:#f3f5f8;border-radius:10px">
        @if($user->user_type === 'dealer')
            <p style="margin:0 0 12px"><strong>Anunțurile parcului tău</strong></p>
            <p style="margin:0">În „Anunțuri active” poți modifica prețul și detaliile fiecărei mașini. Apasă „Reactualizează” lângă un anunț ca să îl readuci gratuit printre cele mai recente.</p>
        @else
            <p style="margin:0 0 12px"><strong>Cauți o mașină?</strong> Salvează căutarea la favorite. Data viitoare vezi ce a mai apărut fără să alegi din nou filtrele.</p>
            <p style="margin:0"><strong>Vinzi o mașină?</strong> Publică gratuit. Apoi, cu un clic pe „Reactualizează”, îți readuci anunțul printre cele mai recente.</p>
        @endif
    </div>
    <p style="color:#526174;font-size:13px">Dacă nu ai solicitat confirmarea, poți ignora acest email.</p>
@endsection
