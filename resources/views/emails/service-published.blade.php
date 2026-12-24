@extends('emails.layout', ['actionInBody' => !$single])

@section('body')
    <p style="margin:0 0 16px">{{ $single ? 'Anunțul tău este vizibil pe iaAuto.ro.' : 'Anunțurile tale sunt vizibile pe iaAuto.ro.' }}</p>
    @foreach($items as $item)
        @if($item['photo'])
            <a href="{{ $item['url'] }}"><img src="{{ $item['photo'] }}" width="532" alt="{{ $item['label'] }}" style="display:block;width:100%;height:auto;border-radius:10px"></a>
        @endif
        <div style="padding:14px 0;border-bottom:1px solid #e5e7eb">
            <a href="{{ $item['url'] }}" style="color:#111827;text-decoration:none;font-size:17px;font-weight:bold">{{ $item['label'] }}</a>
            @if($item['price'])
                <strong style="color:#111827"> · {{ $item['price'] }}</strong>
            @endif
            <br>
            @if($item['photos'])
                {{ $item['photos'] === 1 ? 'O fotografie' : $item['photos'].($item['photos'] >= 20 ? ' de' : '').' fotografii' }}
            @else
                Fără poze · <a style="color:#b91c1c;font-weight:bold" href="{{ $item['edit'] }}">Adaugă poze</a>
            @endif
        </div>
    @endforeach
@endsection

@section('after')
    <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="margin-top:{{ $single ? 0 : 22 }}px;border:1px solid #b6e4cc;border-radius:12px;background:#effbf4">
        <tr>
            <td style="padding:18px;font:15px/1.55 Arial,sans-serif;color:#185238">
                <strong style="display:block;font-size:18px;line-height:1.35;color:#105536">Urcă anunțul în listă, gratuit</strong>
                <p style="margin:10px 0 14px">Revino zilnic în cont și apasă <strong>„Reactualizează”</strong> lângă anunț. Îl poți aduce printre cele mai recente chiar și <strong>de mai multe ori pe zi</strong>.</p>
                <a href="{{ route('account.index', ['tab' => 'anunturi']) }}" style="display:inline-block;background:#137342;padding:10px 16px;border-radius:8px;color:#ffffff;text-decoration:none;font-weight:bold"><span style="font-size:19px;vertical-align:middle" aria-hidden="true">↻</span> &nbsp;Deschide anunțurile active</a>
            </td>
        </tr>
    </table>
@endsection
