<section aria-labelledby="dealer-gallery-heading" data-dealer-profile-gallery>
    <h3 id="dealer-gallery-heading" class="mb-3 font-bold text-gray-950 dark:text-white">Fotografii din parc</h3>
    <div class="grid grid-cols-2 gap-2 sm:grid-cols-3 sm:gap-3 xl:grid-cols-4">
        @foreach($galleryUrls as $imageUrl)
            <a href="{{ $imageUrl }}" data-dealer-gallery-photo
               class="group relative block aspect-[4/3] overflow-hidden rounded-lg bg-gray-100 focus-visible:outline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-[#C81424] dark:bg-[#262326]">
                <img src="{{ $imageUrl }}" alt="{{ $dealerDisplayName }} – fotografia {{ $loop->iteration }}"
                     class="h-full w-full object-cover motion-safe:transition-transform motion-safe:group-hover:scale-105" loading="lazy" decoding="async">
            </a>
        @endforeach
    </div>

    <dialog id="dealer-profile-gallery-dialog" aria-label="Galerie foto {{ $dealerDisplayName }}"
            class="m-auto w-[calc(100%-1.5rem)] max-w-5xl overflow-y-auto rounded-2xl bg-[#191619] p-3 text-white shadow-2xl backdrop:bg-black/80 sm:p-4">
        <div class="mb-2 flex min-h-11 items-center justify-between gap-3">
            <p class="px-2 text-sm font-semibold" data-dealer-gallery-counter aria-live="polite">1 / {{ count($galleryUrls) }}</p>
            <form method="dialog">
                <button type="submit" autofocus aria-label="Închide galeria"
                        class="inline-flex h-11 w-11 items-center justify-center rounded-lg text-2xl hover:bg-white/10">&times;</button>
            </form>
        </div>
        <img src="{{ $firstGalleryUrl }}" alt="{{ $dealerDisplayName }} – fotografia 1" data-dealer-gallery-image
             class="mx-auto max-h-[68dvh] w-full rounded-lg object-contain" loading="lazy">
        @if(count($galleryUrls) > 1)
            <div class="mt-2 flex justify-between gap-2">
                <button type="button" data-dealer-gallery-previous class="min-h-11 rounded-lg px-3 text-sm font-semibold hover:bg-white/10">Anterioară</button>
                <button type="button" data-dealer-gallery-next class="min-h-11 rounded-lg px-3 text-sm font-semibold hover:bg-white/10">Următoare</button>
            </div>
        @endif
    </dialog>
</section>

<script>
    (() => {
        const gallery = document.querySelector('[data-dealer-profile-gallery]');
        const dialog = gallery.querySelector('dialog');
        if (typeof dialog.showModal !== 'function') return;

        const photos = Array.from(gallery.querySelectorAll('[data-dealer-gallery-photo]'));
        const image = dialog.querySelector('[data-dealer-gallery-image]');
        const counter = dialog.querySelector('[data-dealer-gallery-counter]');
        let activePhoto = 0;
        let opener;
        let touchStart;

        function showPhoto(index) {
            activePhoto = (index + photos.length) % photos.length;
            const photo = photos[activePhoto];
            image.src = photo.href;
            image.alt = photo.querySelector('img').alt;
            counter.textContent = `${activePhoto + 1} / ${photos.length}`;
        }

        photos.forEach((photo, index) => {
            photo.addEventListener('click', (event) => {
                if (event.ctrlKey || event.metaKey || event.shiftKey || event.altKey) return;

                event.preventDefault();
                opener = photo;
                showPhoto(index);
                dialog.showModal();
            });
        });

        dialog.querySelector('[data-dealer-gallery-previous]')?.addEventListener('click', () => showPhoto(activePhoto - 1));
        dialog.querySelector('[data-dealer-gallery-next]')?.addEventListener('click', () => showPhoto(activePhoto + 1));
        dialog.addEventListener('click', (event) => {
            if (event.target !== dialog) return;

            const bounds = dialog.getBoundingClientRect();
            if (event.clientX < bounds.left || event.clientX > bounds.right || event.clientY < bounds.top || event.clientY > bounds.bottom) {
                dialog.close();
            }
        });
        dialog.addEventListener('keydown', (event) => {
            if (event.key === 'ArrowLeft' || event.key === 'ArrowRight') {
                event.preventDefault();
                showPhoto(activePhoto + (event.key === 'ArrowLeft' ? -1 : 1));
            }
        });
        image.addEventListener('touchstart', (event) => {
            touchStart = event.touches[0];
        }, { passive: true });
        image.addEventListener('touchend', (event) => {
            if (!touchStart || photos.length < 2) return;

            const touch = event.changedTouches[0];
            const delta = touch.clientX - touchStart.clientX;
            if (Math.abs(delta) > 48 && Math.abs(delta) > Math.abs(touch.clientY - touchStart.clientY)) {
                showPhoto(activePhoto + (delta < 0 ? 1 : -1));
            }
            touchStart = null;
        }, { passive: true });
        dialog.addEventListener('close', () => opener?.focus());
    })();
</script>
