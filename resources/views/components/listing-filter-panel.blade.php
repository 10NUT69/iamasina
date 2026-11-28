<div id="filters-overlay" class="fixed inset-0 bg-black/40 z-[1000] hidden lg:hidden"></div>
<div id="filters-panel"
     class="fixed inset-0 z-[1001] hidden pointer-events-none lg:static lg:block lg:z-auto lg:pointer-events-auto">
    <div class="filters-panel-sheet pointer-events-auto bg-white dark:bg-[#1E1E1E] h-full lg:h-auto w-full max-w-md lg:max-w-none lg:rounded-2xl lg:shadow-md border border-gray-200 dark:border-[#333333] overflow-y-auto lg:overflow-visible">
        <div class="sticky top-0 z-20 flex items-center justify-between px-4 py-2.5 border-b border-gray-200 bg-white dark:bg-[#1E1E1E] dark:border-[#333333] lg:hidden">
            <h2 class="text-lg font-bold text-gray-900 dark:text-white">Filtrează</h2>
            <button type="button" id="close-filters" aria-label="Închide filtrele" class="inline-flex h-9 w-9 items-center justify-center rounded-full border border-gray-200 bg-white text-gray-600 shadow-sm transition hover:border-[#C81424] hover:text-[#C81424] dark:border-[#333333] dark:bg-[#2d2d2d] dark:text-gray-200">
                <svg xmlns="http://www.w3.org/2000/svg" class="h-4 w-4" viewBox="0 0 20 20" fill="currentColor">
                    <path fill-rule="evenodd" d="M4.293 4.293a1 1 0 011.414 0L10 8.586l4.293-4.293a1 1 0 111.414 1.414L11.414 10l4.293 4.293a1 1 0 01-1.414 1.414L10 11.414l-4.293 4.293a1 1 0 01-1.414-1.414L8.586 10 4.293 5.707a1 1 0 010-1.414z" clip-rule="evenodd"/>
                </svg>
            </button>
        </div>

        {{ $slot }}
    </div>
</div>

@push('page_styles')
<style>
    @media (max-width: 1023px) {
        #filters-overlay,
        #filters-panel {
            top: 0;
            bottom: 0;
            height: auto;
        }

        #filters-panel .filters-panel-sheet {
            height: auto;
            max-height: 100dvh;
            border-bottom-left-radius: 0.75rem;
            border-bottom-right-radius: 0.75rem;
            border-top-left-radius: 0;
            border-top-right-radius: 0;
        }
    }
</style>
@endpush
