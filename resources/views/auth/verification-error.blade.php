<x-guest-layout>
    @if($reason === 'wrong-account')
        <h1 class="text-xl font-bold">Ești autentificat în alt cont</h1>
        <p class="mt-3 text-sm text-gray-700 dark:text-gray-300">Acest link de confirmare aparține unui alt cont iaAuto.ro. Autentifică-te în contul pentru care ai primit emailul.</p>
    @else
        <h1 class="text-xl font-bold">{{ $reason === 'expired' ? 'Linkul de confirmare a expirat' : 'Linkul de confirmare nu este valid' }}</h1>
        <p class="mt-3 text-sm text-gray-700 dark:text-gray-300">Pentru a primi un link nou, intră în contul pentru care ai cerut confirmarea și apasă „Retrimite emailul”.</p>
    @endif
</x-guest-layout>
