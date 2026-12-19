<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\DealerFeedListing;
use App\Models\DealerFeedSource;
use App\Models\Service;
use App\Services\IndexNowService;
use App\Support\ServiceImageStorage;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AdminServiceController extends Controller
{
    // ==========================================================
    // 1. LISTA ANUNȚURI
    // ==========================================================
    public function index(Request $request)
    {
        // withTrashed() este obligatoriu ca să vedem și ce e în "Coș"
        $query = Service::withTrashed()->with([
            'user',
            'category',
            'county',
            'locality',
            'brandRel',
            'modelRel',
            'generation.model.brand',
        ]);

        // Căutare
        if ($request->filled('search')) {
            $s = $request->search;
            $query->where(function($q) use ($s) {
                $q->where('title', 'like', "%$s%")
                  ->orWhere('id', $s)
                  ->orWhereHas('user', function($u) use ($s) {
                      $u->where('email', 'like', "%$s%");
                  });
            });
        }

        // Filtrare Status
        if ($request->filled('status')) {
            if ($request->status === 'trashed') {
                $query->onlyTrashed()->where(function ($query) {
                    $query->where('status', '!=', Service::STATUS_DEACTIVATED)->orWhereNull('images');
                });
            } elseif ($request->status === 'active') {
                $query->where('status', 'active')->whereNull('deleted_at');
            } elseif ($request->status === 'deactivated') {
                $query->onlyTrashed()
                    ->where('status', Service::STATUS_DEACTIVATED)
                    ->whereNotNull('images');
            } elseif ($request->status === 'inactive') {
                $query->where('status', '!=', 'active')->whereNull('deleted_at');
            }
        }

        $services = $query->orderBy('created_at', 'desc')->paginate(20)->withQueryString();

        return view('admin.services.index', compact('services'));
    }

    public function submitIndexNow(IndexNowService $indexNow)
    {
        $submitted = 0;
        $failedBatches = 0;

        $total = Service::query()
            ->where('status', 'active')
            ->withoutTrashed()
            ->count();

        if ($total === 0) {
            return back()->with('error', 'IndexNow: nu există anunțuri active de trimis.');
        }

        Service::query()
            ->with([
                'county',
                'locality.county',
                'brandRel',
                'modelRel',
                'generation.model.brand',
            ])
            ->where('status', 'active')
            ->withoutTrashed()
            ->orderBy('id')
            ->chunkById(10000, function ($services) use ($indexNow, &$submitted, &$failedBatches) {
                $urls = $services
                    ->map(fn (Service $service) => $service->public_url)
                    ->filter(fn (string $url) => $url !== url('/'))
                    ->values()
                    ->all();

                if ($urls === []) {
                    return;
                }

                if ($indexNow->submit($urls)) {
                    $submitted += count($urls);
                    return;
                }

                $failedBatches++;
            });

        if ($submitted === 0) {
            return back()->with('error', 'IndexNow: nu am putut trimite URL-urile. Verifică APP_URL și fișierul cheie.');
        }

        if ($failedBatches > 0) {
            return back()->with('error', "IndexNow: am trimis {$submitted} URL-uri, dar {$failedBatches} loturi au eșuat.");
        }

        return back()->with('success', "IndexNow: am trimis {$submitted} URL-uri active.");
    }

    // ==========================================================
    // 1B. EDIT FORM (ADMIN)
    // ==========================================================
    public function edit($id)
    {
        $service = Service::withTrashed()
            ->with([
                'category',
                'county',
                'locality',
                'user',
                'brandRel',
                'modelRel',
                'generation.model.brand',
                'combustibil',
                'cutieViteze',
                'caroserie',
                'culoare',
                'tractiune',
                'normaPoluare',
                'culoareOpt',
            ])
            ->findOrFail($id);

        $categories = Category::orderBy('sort_order')->orderBy('name')->get();

        return view('admin.services.edit', compact('service', 'categories'));
    }

    // ==========================================================
    // 1C. UPDATE (ADMIN)
    // ==========================================================
    public function update(Request $request, $id)
    {
        $data = $request->validate([
            'title'       => ['required', 'string', 'max:255'],
            'description' => ['required', 'string', 'max:10000'],
            'category_id' => ['required', 'exists:categories,id'],
            'price_value' => ['nullable', 'numeric'],
            'price_type'  => ['required', 'in:fixed,negotiable'],
            'currency'    => ['required', 'in:RON,EUR'],
            'phone'       => ['nullable', 'string', 'max:30'],
            'email'       => ['nullable', 'email', 'max:120'],
            'status'      => ['required', 'in:active,pending,expired,rejected,deactivated'],
            'original_status' => ['sometimes', 'string'],
        ]);

        DB::transaction(function () use ($id, $data) {
            $service = Service::withTrashed()->lockForUpdate()->findOrFail($id);
            $status = $data['status'];
            if (isset($data['original_status']) && $data['original_status'] !== $service->status) {
                throw ValidationException::withMessages(['status' => 'Starea anunțului s-a schimbat. Reîncarcă pagina.']);
            }
            unset($data['status'], $data['original_status']);
            $service->fill($data);
            if ($status === $service->status) {
                $service->save();
            } elseif (! $this->changeStatus($service, $status)) {
                throw ValidationException::withMessages(['status' => 'Această schimbare de stare nu este disponibilă.']);
            }
        });

        return back()->with('success', 'Anuntul a fost actualizat.');
    }

    // ==========================================================
    // 1D. DELETE IMAGE (ADMIN)
    // ==========================================================
    public function deleteImage(Request $request, $id)
    {
        $service = Service::withTrashed()->findOrFail($id);

        $request->validate([
            'image' => ['required', 'string'],
        ]);

        $imageName = $request->input('image');
        $images = $service->images;

        if (is_string($images)) {
            $images = json_decode($images, true);
        }

        if (!is_array($images)) {
            $images = [];
        }

        if (!in_array($imageName, $images, true)) {
            return back()->with('error', 'Imaginea nu a fost găsită în acest anunț.');
        }

        $images = array_values(array_filter($images, fn ($image) => $image !== $imageName));

        ServiceImageStorage::deleteImageFiles($imageName);

        $service->images = $images ?: ($service->isDeactivated() ? [] : null);
        $service->save();

        return back()->with('success', 'Imagine stearsa.');
    }

    // ==========================================================
    // 2. BULK ACTIONS (LOGICA PRINCIPALĂ CERUTĂ)
    // ==========================================================
    public function bulkAction(Request $request)
    {
        $action = $request->input('action');
        $rawIds = $request->input('ids'); // Vine ca string "1,2,5" din JS

        if (empty($rawIds)) {
            return back()->with('error', 'Nu ai selectat nimic.');
        }

        $ids = explode(',', $rawIds);

        if (in_array($action, ['activate', 'deactivate'], true)) {
            $status = $action === 'activate' ? 'active' : Service::STATUS_DEACTIVATED;
            $count = DB::transaction(function () use ($ids, $status) {
                $services = Service::withTrashed()->whereIn('id', $ids)->orderBy('id')->lockForUpdate()->get();
                $changed = 0;
                foreach ($services as $service) {
                    if ($this->changeStatus($service, $status)) {
                        $changed++;
                    }
                }

                return $changed;
            });

            return back()->with('success', "Anunțuri actualizate: {$count}.");
        }

        // Luăm TOATE serviciile (inclusiv cele șterse)
        $services = Service::withTrashed()->whereIn('id', $ids)->get();
        $count = 0;

        foreach ($services as $service) {
            switch ($action) {
                // C. SOFT DELETE (Mută în Coș + Șterge Poze)
                case 'soft_delete':
                    if ($this->moveToTrash($service)) {
                        $count++;
                    }
                    break;

                // D. FORCE DELETE (Șterge Definitiv)
                case 'force_delete':
                    $this->deleteImages($service);     // Ștergem pozele (safety check)
                    $service->forceDelete();           // Ștergem rândul din SQL
                    $count++;
                    break;
            }
        }

        return back()->with('success', "Acțiunea '{$action}' a fost aplicată pe {$count} anunțuri.");
    }

    // ==========================================================
    // 3. ȘTERGERE INDIVIDUALĂ (Butoanele de pe rând)
    // ==========================================================
    public function destroy(Request $request, $id)
    {
        $service = Service::withTrashed()->findOrFail($id);
        
        // Verificăm dacă s-a cerut explicit Force Delete (din butonul roșu plin)
        $force = $request->has('force') && $request->force == '1';

        // CAZ: FORCE DELETE (Definitiv)
        if ($force) {
            $this->deleteImages($service);
            $service->forceDelete();
            return back()->with('success', 'Anunț șters DEFINITIV.');
        }

        // CAZ: SOFT DELETE (Coș)
        if (! $this->moveToTrash($service)) {
            return back()->with('error', 'Anunțul nu mai poate fi mutat în coș. Reîncarcă pagina.');
        }

        return back()->with('success', 'Anunț mutat în coș.');
    }

    public function trashImportedStock(Request $request, DealerFeedSource $source): RedirectResponse
    {
        $input = $request->validate([
            'run_id' => ['required', 'integer', 'min:1'],
            'expected_count' => ['required', 'integer', 'min:1'],
        ]);
        $moved = DB::transaction(function () use ($source, $input) {
            $source = DealerFeedSource::query()->lockForUpdate()->findOrFail($source->id);
            $run = $source->runs()->where('import_status', 'prepared')->findOrFail($input['run_id']);
            if ($run->importedListings()->whereIn('import_status', ['waiting', 'processing'])->exists()) {
                return null;
            }
            $services = $run->importedServices()->where('dealer_feed_listings.source_id', $source->id)
                ->where('services.user_id', $source->dealer_id)
                ->orderBy('services.id')->lockForUpdate()->get(['services.id', 'services.user_id', 'services.images']);
            if ($services->count() !== (int) $input['expected_count']) {
                return null;
            }

            foreach ($services as $service) {
                $this->moveToTrash($service);
            }

            return $services->count();
        });

        return redirect()->route('admin.dealer-feeds.index')->withFragment('feed-history')->with(
            $moved === null ? 'error' : 'success',
            $moved === null
                ? 'Numărul anunțurilor importate s-a schimbat. Verifică selecția și confirmă din nou.'
                : $moved.' anunțuri importate au fost mutate în coș.'
        );
    }

    // ==========================================================
    // 4. TOGGLE INDIVIDUAL
    // ==========================================================
    public function toggle(Request $request, $id)
    {
        $input = $request->validate(['target_status' => ['sometimes', 'in:active,deactivated']]);
        $changed = DB::transaction(function () use ($id, $input) {
            $service = Service::withTrashed()->lockForUpdate()->findOrFail($id);
            $status = $input['target_status'] ?? ($service->status === 'active' ? Service::STATUS_DEACTIVATED : 'active');

            return $this->changeStatus($service, $status);
        });

        return $changed
            ? back()->with('success', 'Status actualizat.')
            : back()->with('error', 'Starea anunțului nu permite această acțiune. Reîncarcă pagina.');
    }

    private function changeStatus(Service $service, string $status): bool
    {
        if ($status === $service->status) {
            return false;
        }

        if ($service->trashed()) {
            if (! $service->isDeactivated() || $status !== 'active') {
                return false;
            }
            $service->reactivateListing();

            return true;
        }

        if ($status === Service::STATUS_DEACTIVATED) {
            if ($service->status !== 'active') {
                return false;
            }
            $service->deactivateListing();

            return true;
        }

        // Păstrăm schimbările de status existente pentru anunțurile neșterse.
        $service->status = $status;
        $service->is_active = $status === 'active';

        return $service->save();
    }

    // ==========================================================
    // HELPER IMAGINI
    // ==========================================================
    private function moveToTrash(Service $service): bool
    {
        return DB::transaction(function () use ($service) {
            $current = Service::withTrashed()->where('user_id', $service->user_id)->lockForUpdate()->find($service->id);
            if (! $current || $current->trashed() !== $service->trashed()
                || ($current->trashed() && ! $current->isDeactivated())) {
                return false;
            }

            $images = $current->images;
            if ($current->status === Service::STATUS_DEACTIVATED) {
                // Ca la ștergerea din cont, păstrăm rândul și oprim reactivarea.
                $current->status = 'expired';
                DealerFeedListing::where('service_id', $current->id)
                    ->whereNotNull('feed_missing_since')
                    ->update(['feed_missing_since' => null, 'feed_withdrawn' => false]);
            }
            $current->images = null;
            $current->save();
            $current->delete();
            DB::afterCommit(fn () => ServiceImageStorage::deleteServiceImages($images));

            return true;
        });
    }

    private function deleteImages($service)
    {
        ServiceImageStorage::deleteServiceImages($service->images);
    }
}
