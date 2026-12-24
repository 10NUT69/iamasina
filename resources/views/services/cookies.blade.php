@extends('layouts.app')

@section('title', 'Politica de cookies')
@section('meta_title', 'Politica de cookies - iaAuto')
@section('meta_description', 'Află ce cookie-uri folosește iaAuto, de ce sunt necesare și cum poți gestiona preferințele pentru analytics și marketing.')

@section('content')
<div class="max-w-5xl mx-auto">

    <header class="mb-6 md:mb-8">
        <h1 class="text-2xl md:text-3xl lg:text-4xl font-extrabold text-gray-900 dark:text-gray-100 mb-2">
            Politica de cookies
        </h1>

        <p class="text-sm md:text-base text-gray-600 dark:text-gray-300 max-w-3xl text-justify">
            Poți folosi iaAuto și dacă refuzi cookie-urile opționale. Pe paginile publice, Google poate primi
            semnale de măsurare fără cookie-uri înainte să alegi și după un refuz. Mai jos explicăm ce înseamnă fiecare opțiune.
        </p>

        <p class="mt-2 text-[11px] text-gray-400 dark:text-gray-500 text-justify">
            Actualizată la 24.12.2026
        </p>
    </header>

    <section class="space-y-4 md:space-y-5 mb-8">

        <article class="bg-white dark:bg-[#18181B] rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800 p-4 md:p-5">
            <h2 class="text-base md:text-lg font-bold text-gray-900 dark:text-gray-100 mb-2">
                1. Ce sunt cookie-urile
            </h2>

            <p class="text-sm text-gray-700 dark:text-gray-300 leading-relaxed text-justify">
                Cookie-urile sunt fișiere mici sau informații salvate în browserul tău atunci când vizitezi un site. Ele pot ajuta site-ul să funcționeze corect,
                să păstreze o sesiune de autentificare, să rețină preferințe sau să ofere informații statistice despre modul în care este folosită platforma.
            </p>

            <p class="mt-2 text-sm text-gray-700 dark:text-gray-300 leading-relaxed text-justify">
                Pe iaAuto folosim cookie-uri strict necesare pentru funcționare și, doar dacă îți dai acordul, cookie-uri opționale pentru analytics sau marketing.
                Refuzarea cookie-urilor opționale nu blochează folosirea site-ului.
            </p>
        </article>

        <article class="bg-white dark:bg-[#18181B] rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800 p-4 md:p-5">
            <h2 class="text-base md:text-lg font-bold text-gray-900 dark:text-gray-100 mb-2">
                2. Tipuri de cookie-uri folosite
            </h2>

            <div class="space-y-3 text-sm text-gray-700 dark:text-gray-300 leading-relaxed">
                <div class="rounded-xl border border-gray-100 dark:border-gray-800 p-3">
                    <h3 class="font-bold text-gray-900 dark:text-gray-100">Cookie-uri necesare</h3>
                    <p class="mt-1 text-justify">
                        Mențin sesiunea și autentificarea și protejează formularele împotriva cererilor neautorizate.
                        Acestea rămân active indiferent de opțiunile din banner.
                    </p>
                </div>

                <div class="rounded-xl border border-gray-100 dark:border-gray-800 p-3">
                    <h3 class="font-bold text-gray-900 dark:text-gray-100">Cookie-uri de analytics</h3>
                    <p class="mt-1 text-justify">
                        Dacă alegi Analytics, Google Analytics 4 poate citi și scrie cookie-uri precum <code>_ga</code> și
                        <code>_ga_*</code> pentru a distinge vizitele și sesiunile. Putem măsura și publicarea cu succes a unui anunț.
                    </p>
                </div>

                <div class="rounded-xl border border-gray-100 dark:border-gray-800 p-3">
                    <h3 class="font-bold text-gray-900 dark:text-gray-100">Cookie-uri de marketing</h3>
                    <p class="mt-1 text-justify">
                        Dacă accepți Marketing, permitem folosirea cookie-urilor publicitare, a datelor pentru publicitate și
                        personalizarea reclamelor prin Google. Meta Pixel se încarcă numai cu acest acord și poate utiliza
                        identificatori precum <code>_fbp</code> și <code>_fbc</code> pentru a măsura campaniile.
                    </p>
                </div>
            </div>
        </article>

        <article class="bg-white dark:bg-[#18181B] rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800 p-4 md:p-5">
            <h2 class="text-base md:text-lg font-bold text-gray-900 dark:text-gray-100 mb-2">
                3. Consimțământ și preferințe
            </h2>

            <p class="text-sm text-gray-700 dark:text-gray-300 leading-relaxed text-justify">
                În banner poți alege „Accept toate”, „Refuz toate” sau „Administrează preferințele”. În setări, Analytics și Marketing sunt opțiuni separate.
                Salvăm alegerea și data ei în memoria locală a browserului (<code>localStorage</code>), sub cheia
                <code class="break-all">iaauto_cookie_consent</code>, până când schimbi opțiunile sau ștergi datele site-ului.
                Dacă browserul blochează stocarea, alegerea poate fi cerută din nou.
            </p>

            <p class="mt-2 text-sm text-gray-700 dark:text-gray-300 leading-relaxed text-justify">
                Poți retrage acordul oricând din <strong>Setări cookies</strong>, în josul paginii.
                Actualizăm permisiunile și încercăm să ștergem cookie-urile opționale cunoscute pentru categoria dezactivată.
                Poți șterge și manual datele site-ului. Retragerea nu șterge automat datele transmise anterior.
            </p>

            <button type="button"
                    onclick="window.openCookieSettings && window.openCookieSettings()"
                    class="mt-4 inline-flex items-center justify-center rounded-xl bg-[#C81424] px-5 py-2.5 text-sm font-bold text-white transition hover:bg-[#a6101d]">
                Deschide setările cookies
            </button>
        </article>

        <article class="bg-white dark:bg-[#18181B] rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800 p-4 md:p-5">
            <h2 class="text-base md:text-lg font-bold text-gray-900 dark:text-gray-100 mb-2">
                4. Ce se transmite către Google și Meta
            </h2>

            <p class="text-sm text-gray-700 dark:text-gray-300 leading-relaxed text-justify">
                Folosim <strong>Google Consent Mode v2 în modul avansat</strong>. Pe paginile publice măsurate, eticheta Google
                se poate încărca înainte să alegi. Inițial, toate permisiunile opționale sunt refuzate. Dacă ai salvat deja
                o alegere, o aplicăm înainte de măsurarea paginii.
            </p>

            <p class="mt-2 text-sm text-gray-700 dark:text-gray-300 leading-relaxed text-justify">
                <strong>Dacă nu alegi nimic sau refuzi toate opțiunile</strong>, Google poate primi semnale fără cookie-uri
                de analiză sau publicitate. Acestea pot include starea acordului, ora, pagina vizitată, sursa vizitei
                și informații despre browser. Google le poate folosi pentru estimări statistice. Meta Pixel rămâne inactiv.
            </p>
            <p class="mt-2 text-sm text-gray-700 dark:text-gray-300 leading-relaxed">
                Cu acordul pentru Marketing, Meta poate primi informații despre vizualizarea paginilor publice și publicarea
                unui anunț. Poți consulta și explicațiile oferite de
                <a class="font-semibold underline" href="https://policies.google.com/technologies/partner-sites?hl=ro" rel="noreferrer">Google</a> și
                <a class="font-semibold underline" href="https://www.facebook.com/privacy/policies/cookies/" rel="noreferrer">Meta</a>.
            </p>
        </article>

        <article class="bg-white dark:bg-[#18181B] rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800 p-4 md:p-5">
            <h2 class="text-base md:text-lg font-bold text-gray-900 dark:text-gray-100 mb-2">
                5. Administrarea cookie-urilor din browser
            </h2>

            <p class="text-sm text-gray-700 dark:text-gray-300 leading-relaxed text-justify">
                Pe lângă setările oferite pe site, poți șterge sau bloca cookie-uri direct din browser. Reține că blocarea cookie-urilor strict necesare poate afecta
                autentificarea, publicarea anunțurilor, mesajele sau alte funcționalități importante ale platformei.
            </p>

            <p class="mt-2 text-sm text-gray-700 dark:text-gray-300 leading-relaxed text-justify">
                Pentru detalii despre datele personale și drepturile tale, consultă și
                <a href="{{ route('page.privacy') }}" class="text-[#C81424] hover:underline">
                    Politica de confidențialitate
                </a>.
            </p>
        </article>

        <article class="bg-white dark:bg-[#18181B] rounded-2xl shadow-sm border border-gray-100 dark:border-gray-800 p-4 md:p-5">
            <h2 class="text-base md:text-lg font-bold text-gray-900 dark:text-gray-100 mb-2">
                6. Contact
            </h2>

            <p class="text-sm text-gray-700 dark:text-gray-300 leading-relaxed text-justify">
                Pentru întrebări despre această politică sau despre modul în care folosim cookie-urile, ne poți contacta la
                <a href="mailto:contact@iaauto.ro" class="text-[#C81424] hover:underline">
                    contact@iaauto.ro
                </a>.
            </p>
        </article>

    </section>
</div>
@endsection
