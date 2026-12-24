<!doctype html>
<html lang="ro">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <title>{{ $heading }}</title>
</head>
<body style="margin:0;padding:0;background:#f3f5f8">
<table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="background:#f3f5f8">
    <tr>
        <td align="center" style="padding:24px 10px">
            <table role="presentation" width="100%" cellpadding="0" cellspacing="0" style="max-width:580px;background:#ffffff;border:1px solid #e3e7ed;border-radius:16px">
                <tr>
                    <td bgcolor="#b71323" style="padding:14px 24px;border-radius:15px 15px 0 0;background-image:linear-gradient(110deg,#8f1b28,#d11226)">
                        <a href="{{ config('app.url') }}" style="color:#ffffff;text-decoration:none">
                            <img src="{{ asset('images/iaauto-logo-email.png') }}" width="150" height="40" alt="iaAuto.ro" style="display:block;border:0;color:#ffffff;font:bold 22px Arial,sans-serif">
                        </a>
                    </td>
                </tr>
                <tr>
                    <td style="padding:24px;font:15px/1.6 Arial,sans-serif;color:#364152;overflow-wrap:anywhere">
                        <h1 style="font-size:23px;line-height:1.25;color:#111827;margin:0 0 18px">{{ $heading }}</h1>
                        @unless($hideGreeting ?? false)
                            <p style="margin:0 0 10px">Salut{{ !empty($user->name) ? ', '.$user->name : '' }}!</p>
                        @endunless
                        @yield('body')
                        @unless($actionInBody ?? false)
                            <table role="presentation" cellpadding="0" cellspacing="0" style="margin:22px 0">
                                <tr>
                                    <td bgcolor="#c81424" style="border-radius:9px">
                                        <a href="{{ $actionUrl }}" style="display:inline-block;padding:13px 20px;color:#ffffff;text-decoration:none;font:bold 15px/1.4 Arial,sans-serif">{{ $action }}</a>
                                    </td>
                                </tr>
                            </table>
                        @endunless
                        @yield('after')
                        <p style="margin:20px 0 0">Mulțumim,<br><strong style="color:#182234">Echipa iaAuto.ro</strong></p>
                    </td>
                </tr>
                <tr>
                    <td style="border-top:1px solid #e5e7eb;padding:16px 24px;background:#f9fafb;border-radius:0 0 15px 15px;font:12px/1.6 Arial,sans-serif;color:#526174">
                        Dacă butonul „{{ $action }}” nu funcționează, deschide acest link în browser.<br>
                        <a style="color:#44546a;word-break:break-all;overflow-wrap:anywhere" href="{{ $actionUrl }}">{{ $actionUrl }}</a>
                    </td>
                </tr>
            </table>
        </td>
    </tr>
</table>
</body>
</html>
