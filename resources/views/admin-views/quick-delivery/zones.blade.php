@extends('layouts.admin.app')

@section('title', translate('Service Zones'))

@section('content')
    @php($zone = $editing)
    <div class="content container-fluid">
        <div class="mb-3 mb-sm-20">
            <h2 class="h1 mb-0 text-capitalize">{{ translate('Quick Delivery') }}</h2>
        </div>
        @include('admin-views.quick-delivery._menu')

        <div class="card mb-3">
            <div class="card-body">
                <h4 class="mb-3">{{ $zone ? translate('Edit Service Zone') : translate('Add Service Zone') }}</h4>
                <form action="{{ route('admin.settings.quick-delivery.zones.save', $zone?->id) }}" method="POST" class="row g-3">
                    @csrf
                    <div class="col-md-4">
                        <label class="form-label">{{ translate('Zone name') }}</label>
                        <input type="text" name="name" class="form-control" value="{{ old('name', $zone?->name) }}" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">{{ translate('Radius (km)') }}</label>
                        <input type="number" step="0.1" min="0.5" max="50" name="radius_km" class="form-control" value="{{ old('radius_km', $zone?->radius_km ?? 5) }}" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">{{ translate('Opens at') }}</label>
                        <input type="time" name="opens_at" class="form-control" value="{{ old('opens_at', substr($zone?->opens_at ?? '08:00', 0, 5)) }}" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">{{ translate('Closes at') }}</label>
                        <input type="time" name="closes_at" class="form-control" value="{{ old('closes_at', substr($zone?->closes_at ?? '22:00', 0, 5)) }}" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">{{ translate('Timezone') }}</label>
                        <input type="text" name="timezone" class="form-control" value="{{ old('timezone', $zone?->timezone ?? config('app.timezone')) }}" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">{{ translate('Delivery target (minutes)') }}</label>
                        <input type="number" min="5" max="240" name="delivery_target_minutes" class="form-control" value="{{ old('delivery_target_minutes', $zone?->delivery_target_minutes ?? 30) }}" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">{{ translate('Minutes per km') }}</label>
                        <input type="number" min="1" max="60" name="minutes_per_km" class="form-control" value="{{ old('minutes_per_km', $zone?->minutes_per_km ?? 4) }}" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">{{ translate('Rider buffer (minutes)') }}</label>
                        <input type="number" min="0" max="60" name="rider_buffer_minutes" class="form-control" value="{{ old('rider_buffer_minutes', $zone?->rider_buffer_minutes ?? 5) }}" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">{{ translate('Base fee') }}</label>
                        <input type="number" step="0.01" min="0" name="base_fee" class="form-control" value="{{ old('base_fee', $zone?->base_fee ?? 0) }}" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">{{ translate('Fee per km') }}</label>
                        <input type="number" step="0.01" min="0" name="per_km_fee" class="form-control" value="{{ old('per_km_fee', $zone?->per_km_fee ?? 0) }}" required>
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">{{ translate('Free delivery over') }}</label>
                        <input type="number" step="0.01" min="0" name="free_delivery_over" class="form-control" value="{{ old('free_delivery_over', $zone?->free_delivery_over) }}">
                    </div>
                    <div class="col-md-2">
                        <label class="form-label">{{ translate('Minimum order amount') }}</label>
                        <input type="number" step="0.01" min="0" name="min_order_amount" class="form-control" value="{{ old('min_order_amount', $zone?->min_order_amount ?? 0) }}" required>
                    </div>
                    <div class="col-md-8">
                        <label class="form-label">{{ translate('PIN codes (comma separated)') }}</label>
                        <input type="text" name="pincodes" class="form-control" value="{{ old('pincodes', implode(', ', $zone?->pincodes ?? [])) }}">
                    </div>
                    <div class="col-md-4 d-flex align-items-end">
                        <label class="d-flex align-items-center gap-2 mb-2">
                            <input type="checkbox" name="is_active" value="1" {{ old('is_active', $zone?->is_active ?? true) ? 'checked' : '' }}>
                            {{ translate('Active') }}
                        </label>
                    </div>
                    <div class="col-12 d-flex gap-2 justify-content-end">
                        @if ($zone)
                            <a href="{{ route('admin.settings.quick-delivery.zones.index') }}" class="btn btn-outline-secondary">{{ translate('Cancel') }}</a>
                        @endif
                        <button type="submit" class="btn btn--primary">{{ translate('Save') }}</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <div class="table-responsive">
                    <table class="table table-hover table-borderless align-middle">
                        <thead class="text-capitalize">
                            <tr>
                                <th>{{ translate('Zone name') }}</th>
                                <th>{{ translate('Radius (km)') }}</th>
                                <th>{{ translate('Operating hours') }}</th>
                                <th>{{ translate('Delivery target (minutes)') }}</th>
                                <th>{{ translate('Quick Stores') }}</th>
                                <th>{{ translate('Status') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($zones as $item)
                                <tr>
                                    <td>{{ $item->name }}</td>
                                    <td>{{ $item->radius_km }}</td>
                                    <td>{{ substr($item->opens_at, 0, 5) }} - {{ substr($item->closes_at, 0, 5) }} ({{ $item->timezone }})</td>
                                    <td>{{ $item->delivery_target_minutes }}</td>
                                    <td>{{ $item->stores_count }}</td>
                                    <td>{{ $item->is_active ? translate('Active') : translate('Inactive') }}</td>
                                    <td class="d-flex gap-2">
                                        <a href="{{ route('admin.settings.quick-delivery.zones.index', ['edit' => $item->id]) }}" class="btn btn-sm btn-outline--primary">{{ translate('Edit') }}</a>
                                        <form action="{{ route('admin.settings.quick-delivery.zones.delete', $item->id) }}" method="POST">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger">{{ translate('Delete') }}</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center text-muted">{{ translate('No records found') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="d-flex justify-content-end mt-3">{{ $zones->links() }}</div>
            </div>
        </div>
    </div>
@endsection
