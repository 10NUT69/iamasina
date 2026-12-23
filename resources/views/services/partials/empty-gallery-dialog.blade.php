<dialog id="emptyGalleryDialog" aria-labelledby="emptyGalleryTitle" aria-describedby="emptyGalleryMessage"
        class="m-auto w-[calc(100%-1.5rem)] max-w-md rounded-2xl bg-white p-6 text-slate-900 shadow-2xl backdrop:bg-black/80 dark:bg-[#252525] dark:text-white">
    <h2 id="emptyGalleryTitle" class="text-lg font-bold">
        {{ $editing ? 'Salvezi anunțul fără poze?' : 'Publici anunțul fără poze?' }}
    </h2>
    <p id="emptyGalleryMessage" class="mt-2 text-sm text-slate-700 dark:text-slate-200">
        <span id="emptyGalleryWarning" class="mb-2 block break-words font-semibold text-red-700 empty:hidden dark:text-red-300"></span>
        {{ $editing ? 'După salvare, galeria anunțului va fi goală.' : 'Pozele îi ajută pe cumpărători să vadă starea mașinii. Le poți adăuga și mai târziu.' }}
    </p>
    <div class="mt-5 flex flex-col gap-2">
        <button type="button" id="addGalleryPhotos" autofocus
                class="rounded-xl bg-[#C81424] px-4 py-3 text-sm font-bold text-white hover:bg-[#94111B]">
            Adaugă poze
        </button>
        <button type="submit" form="wizardForm" id="confirmEmptyGallery"
                class="rounded-xl border border-slate-300 px-4 py-3 text-sm font-semibold hover:bg-gray-100 dark:hover:bg-[#333]">
            {{ $editing ? 'Salvează fără poze' : 'Publică fără poze' }}
        </button>
    </div>
</dialog>
