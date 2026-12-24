{{ $heading }}

Salut{{ $user->name ? ', '.$user->name : '' }}!

{{ $serviceCount === 1 ? 'Anunțul publicat pe '.$periodLabel.' încă nu are fotografii.' : 'Ai '.$serviceCount.' anunțuri publicate pe '.$periodLabel.' care încă nu au fotografii.' }}

Pozele din exterior, din interior și de la bord îi ajută pe cumpărători să vadă starea mașinii.

@foreach($listingItems as $item)
{{ $item['label'] }} · {{ $item['publishedAt'] }}
Adaugă poze
{!! $item['editUrl'] !!}

@endforeach
@if($serviceCount > 1)
{{ $action }}
{!! $actionUrl !!}

@endif
Mulțumim,
Echipa iaAuto.ro
