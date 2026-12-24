{{ $heading }}

Salut{{ $user->name ? ', '.$user->name : '' }}!

{{ $single ? 'Anunțul tău este vizibil pe iaAuto.ro.' : 'Anunțurile tale sunt vizibile pe iaAuto.ro.' }}

@foreach($items as $item)
{{ $item['label'] }}{{ $item['price'] ? ' · '.$item['price'] : '' }}
{!! $item['url'] !!}
@if(!$item['photos'])
Fără poze · Adaugă poze
{!! $item['edit'] !!}
@else
{{ $item['photos'] === 1 ? 'O fotografie' : $item['photos'].($item['photos'] >= 20 ? ' de' : '').' fotografii' }}
@endif

@endforeach
Urcă anunțul în listă, gratuit
Revino zilnic în cont și apasă „Reactualizează” lângă anunț. Îl poți aduce printre cele mai recente chiar și de mai multe ori pe zi.
Deschide anunțurile active
{!! route('account.index', ['tab' => 'anunturi']) !!}

Mulțumim,
Echipa iaAuto.ro
