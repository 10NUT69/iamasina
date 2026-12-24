@extends('emails.layout')

@section('body')
    <p style="margin:0 0 12px">{{ $serviceCount === 1 ? 'Anunțul publicat pe '.$periodLabel.' încă nu are fotografii.' : 'Ai '.$serviceCount.' anunțuri publicate pe '.$periodLabel.' care încă nu au fotografii.' }}</p>
    <p style="margin:0 0 16px">Pozele din exterior, din interior și de la bord îi ajută pe cumpărători să vadă starea mașinii.</p>
    @foreach($listingItems as $item)
        <div style="padding:14px 0;border-bottom:1px solid #e5e7eb">
            <strong style="color:#111827;font-size:17px">{{ $item['label'] }}</strong> · {{ $item['publishedAt'] }}
            @if($serviceCount > 1)
                <br><a href="{{ $item['editUrl'] }}" style="font-weight:bold;color:#b91c1c">Adaugă poze</a>
            @endif
        </div>
    @endforeach
@endsection
