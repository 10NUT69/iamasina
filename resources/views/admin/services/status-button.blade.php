@if(!$service->trashed() || $service->isDeactivated())
    @php($active = $service->status === 'active')
    @php($label = $active ? 'Dezactivează' : ($service->isDeactivated() ? 'Reactivează' : 'Activează'))
    <button type="submit" form="serviceToggleForm" formaction="{{ route('admin.services.toggle', $service->id) }}"
            name="target_status" value="{{ $active ? 'deactivated' : 'active' }}"
            class="p-2 border rounded-lg hover:bg-slate-50 text-slate-500"
            title="{{ $label }}" aria-label="{{ $label }} anunțul {{ $service->title }}">
        <i class="fas {{ $active ? 'fa-pause' : 'fa-play' }}"></i>
    </button>
@endif
