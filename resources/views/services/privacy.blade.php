@extends('layouts.app')

@section('title', 'Politica de confidențialitate')
@section('meta_title', 'Politica de confidențialitate - iaAuto')
@section('meta_description', 'Află cum sunt colectate și utilizate datele tale personale atunci când folosești iaAuto.')

@section('content')
    <div class="max-w-[1536px] mx-auto">
        <header class="mb-6 md:mb-8">
            <h1 class="text-2xl md:text-3xl lg:text-4xl font-extrabold text-gray-900 dark:text-gray-100 mb-2">
                Politica de confidențialitate
            </h1>
            <p class="text-sm md:text-base text-gray-600 dark:text-gray-300 max-w-3xl">
                Platforma iaAuto este administrată de 10NUT, persoană fizică din România.
                Ne poți contacta la <a class="underline" href="mailto:contact@iaauto.ro">contact@iaauto.ro</a>.
            </p>
            <p class="mt-2 text-xs text-gray-500 dark:text-gray-400">Actualizată la 24.12.2026</p>
        </header>

        <section class="space-y-4 md:space-y-5 mb-8">
            <article class="bg-white dark:bg-[#18181B] rounded-xl shadow-sm border border-gray-100 dark:border-gray-800 p-4 md:p-5">
                <h2 class="text-base md:text-lg font-bold text-gray-900 dark:text-gray-100 mb-2">
                    1. Ce date colectăm
                </h2>
                <p class="text-sm text-gray-700 dark:text-gray-300 leading-relaxed">
                    Atunci când îți creezi un cont sau publici un anunț, pot fi colectate date precum numele afișat,
                    adresa de e-mail, telefonul, localizarea anunțului, detaliile mașinii și imaginile încărcate.
                </p>
            </article>

            <article class="bg-white dark:bg-[#18181B] rounded-xl shadow-sm border border-gray-100 dark:border-gray-800 p-4 md:p-5">
                <h2 class="text-base md:text-lg font-bold text-gray-900 dark:text-gray-100 mb-2">
                    2. Cum folosim datele
                </h2>
                <p class="text-sm text-gray-700 dark:text-gray-300 leading-relaxed">
                    Datele sunt folosite pentru administrarea contului, afișarea anunțurilor auto, trimiterea mesajelor
                    de sistem și protejarea platformei împotriva abuzurilor. Nu vindem date personale în scopuri de marketing.
                </p>
            </article>

            <article class="bg-white dark:bg-[#18181B] rounded-xl shadow-sm border border-gray-100 dark:border-gray-800 p-4 md:p-5">
                <h2 class="text-base md:text-lg font-bold text-gray-900 dark:text-gray-100 mb-2">
                    3. Statistici interne
                </h2>
                <p class="text-sm text-gray-700 dark:text-gray-300 leading-relaxed">
                    Separat de Google și Meta, serverul iaAuto înregistrează vizite pentru a măsura traficul, paginile
                    accesate și sursele vizitelor. Datele pot include adresa IP, data și ora, calea paginii, domeniul
                    de proveniență, informații despre browser și dispozitiv și, când ești autentificat, identificatorul
                    contului. Folosim IP-ul pentru a estima numărul de vizitatori distincți. Dacă este activată
                    localizarea aproximativă, IP-ul poate fi transmis serviciului IP-API pentru determinarea țării și orașului.
                    Aceste statistici interne funcționează independent de opțiunile din banner.
                </p>
            </article>

            <article class="bg-white dark:bg-[#18181B] rounded-xl shadow-sm border border-gray-100 dark:border-gray-800 p-4 md:p-5">
                <h2 class="text-base md:text-lg font-bold text-gray-900 dark:text-gray-100 mb-2">
                    4. Măsurarea vizitelor și publicitatea
                </h2>
                <div class="space-y-3 text-sm text-gray-700 dark:text-gray-300 leading-relaxed">
                    <p>
                        Pe paginile publice folosim Google Analytics 4 cu Google Consent Mode v2 în modul avansat.
                        Înainte să alegi și dacă refuzi cookie-urile opționale, Google poate primi semnale fără aceste
                        cookie-uri pentru estimarea traficului. Pot fi transmise pagina, sursa vizitei, ora, starea
                        acordului și informații despre browser. Conectarea la serverele Google implică și transmiterea
                        adresei IP în cadrul conexiunii.
                    </p>
                    <p>
                        <strong>Cu acordul pentru Analytics</strong>, Google poate folosi identificatori din cookie-uri
                        pentru analiza vizitelor și sesiunilor. <strong>Cu acordul pentru Marketing</strong>, Google și
                        Meta pot folosi date despre activitatea pe site și identificatori publicitari pentru măsurarea
                        campaniilor și personalizarea reclamelor. Meta Pixel se încarcă doar cu acordul pentru Marketing.
                    </p>
                    <p>
                        Când publici un anunț, putem raporta publicarea către Google dacă ai acceptat Analytics și către
                        Meta dacă ai acceptat Marketing. Evenimentul nu include datele completate în formular.
                        Paginile de autentificare, resetare a parolei și confirmare a adresei nu încarcă aceste instrumente.
                    </p>
                    <p>
                        Poți schimba sau retrage acordul oricând din
                        <button type="button" class="font-semibold underline" onclick="window.openCookieSettings()">Setări cookies</button>.
                        Retragerea se aplică pentru viitor. Găsești detalii în
                        <a class="font-semibold underline" href="{{ route('page.cookies') }}">Politica de cookies</a>,
                        în <a class="font-semibold underline" href="https://policies.google.com/privacy?hl=ro" rel="noreferrer">politica Google</a>
                        și în <a class="font-semibold underline" href="https://www.facebook.com/privacy/policy/" rel="noreferrer">politica Meta</a>.
                    </p>
                </div>
            </article>

            <article class="bg-white dark:bg-[#18181B] rounded-xl shadow-sm border border-gray-100 dark:border-gray-800 p-4 md:p-5">
                <h2 class="text-base md:text-lg font-bold text-gray-900 dark:text-gray-100 mb-2">
                    5. Stocare și furnizori
                </h2>
                <p class="text-sm text-gray-700 dark:text-gray-300 leading-relaxed">
                    Datele sunt stocate pe serverele folosite pentru găzduirea iaAuto și pe serviciile necesare
                    funcționării platformei, precum e-mailul tranzacțional sau procesarea imaginilor.
                    Furnizorii externi pot prelucra date și în afara Spațiului Economic European.
                    Durata păstrării datelor despre utilizatori și evenimente în Google Analytics depinde
                    de setările proprietății iaAuto. Poți solicita detalii despre păstrarea datelor și
                    garanțiile aplicabile transferurilor la adresa de contact de mai jos.
                </p>
            </article>

            <article class="bg-white dark:bg-[#18181B] rounded-xl shadow-sm border border-gray-100 dark:border-gray-800 p-4 md:p-5">
                <h2 class="text-base md:text-lg font-bold text-gray-900 dark:text-gray-100 mb-2">
                    6. Drepturile tale
                </h2>
                <p class="text-sm text-gray-700 dark:text-gray-300 leading-relaxed">
                    Poți cere acces la date, rectificarea, ștergerea, restricționarea prelucrării sau portabilitatea datelor
                    și te poți opune prelucrării în condițiile legii. Poți solicita și ștergerea anunțurilor sau a contului.
                    Ai dreptul să depui o plângere la
                    <a class="font-semibold underline" href="https://www.dataprotection.ro/" rel="noreferrer">ANSPDCP</a>.
                </p>
            </article>

            <article class="bg-white dark:bg-[#18181B] rounded-xl shadow-sm border border-gray-100 dark:border-gray-800 p-4 md:p-5">
                <h2 class="text-base md:text-lg font-bold text-gray-900 dark:text-gray-100 mb-2">
                    7. Contact pentru date personale
                </h2>
                <p class="text-sm text-gray-700 dark:text-gray-300 leading-relaxed">
                    Pentru întrebări legate de datele tale sau pentru exercitarea drepturilor menționate mai sus, scrie la
                    <a href="mailto:contact@iaauto.ro" class="font-semibold text-[#C81424] hover:underline">contact@iaauto.ro</a>.
                </p>
            </article>
        </section>

        <section class="bg-[#fff4f5] dark:bg-[#2a1013] border border-red-100 dark:border-red-900/40 rounded-xl p-4 md:p-5">
            <h2 class="text-sm md:text-base font-bold text-[#8f111a] dark:text-red-100 mb-2">
                Confidențialitatea ta contează
            </h2>
            <p class="text-xs md:text-sm text-[#7f1d1d] dark:text-red-100/90 leading-relaxed">
                iaAuto nu își propune să colecteze mai multe date decât are nevoie pentru a funcționa normal.
                Dacă ai o nelămurire, trimite-ne un mesaj și verificăm împreună.
            </p>
        </section>
    </div>
@endsection
