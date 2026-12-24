{{ $user->name ? 'Bine ai venit, '.$user->name.'!' : 'Bine ai venit pe iaAuto.ro!' }}

Hai să ne asigurăm că mesajele despre contul tău iaAuto.ro ajung la tine.

Confirmă adresa de email
{!! $url !!}

Linkul este valabil {{ $minutes }} de minute. Dacă ți se cere să te autentifici, folosește contul pentru care ai primit acest mesaj.

@if($user->user_type === 'dealer')
Anunțurile parcului tău
În „Anunțuri active” poți modifica prețul și detaliile fiecărei mașini. Apasă „Reactualizează” lângă un anunț ca să îl readuci gratuit printre cele mai recente.
@else
Cauți o mașină? Salvează căutarea la favorite. Data viitoare vezi ce a mai apărut fără să alegi din nou filtrele.

Vinzi o mașină? Publică gratuit. Apoi, cu un clic pe „Reactualizează”, îți readuci anunțul printre cele mai recente.
@endif

Dacă nu ai solicitat confirmarea, poți ignora acest email.

Mulțumim,
Echipa iaAuto.ro
