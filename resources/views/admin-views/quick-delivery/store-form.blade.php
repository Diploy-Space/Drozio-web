@extends('layouts.admin.app')

@section('title', translate('Quick Stores'))

@section('content')
    <div class="content container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-3 mb-sm-20">
            <h2 class="h1 mb-0 text-capitalize">{{ $store ? translate('Edit Quick Store') : translate('Add Quick Store') }}</h2>
            <a href="{{ route('admin.settings.quick-delivery.stores.index') }}" class="btn btn--secondary">{{ translate('Back') }}</a>
        </div>

        <div class="card">
            <div class="card-body">
                <form action="{{ route('admin.settings.quick-delivery.stores.save', $store?->id) }}" method="POST" class="row g-3">
                    @csrf
                    <div class="col-md-6">
                        <label class="form-label">{{ translate('Shop') }}</label>
                        <select name="shop_id" class="form-control" required {{ $store ? 'readonly' : '' }}>
                            @foreach ($shops as $shop)
                                @if (! $store || $store->shop_id === $shop->id)
                                    <option value="{{ $shop->id }}" {{ (int) old('shop_id', $store?->shop_id) === $shop->id ? 'selected' : '' }}>{{ $shop->name }}</option>
                                @endif
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">{{ translate('Service zone') }}</label>
                        <select name="service_zone_id" class="form-control">
                            <option value="">{{ translate('Default') }}</option>
                            @foreach ($zones as $zone)
                                <option value="{{ $zone->id }}" {{ (int) old('service_zone_id', $store?->service_zone_id) === $zone->id ? 'selected' : '' }}>{{ $zone->name }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('Latitude') }}</label>
                        <input type="number" step="0.0000001" name="latitude" class="form-control" value="{{ old('latitude', $store?->latitude) }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('Longitude') }}</label>
                        <input type="number" step="0.0000001" name="longitude" class="form-control" value="{{ old('longitude', $store?->longitude) }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('PIN code') }}</label>
                        <input type="text" name="pincode" class="form-control" value="{{ old('pincode', $store?->pincode) }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('Preparation time (minutes)') }}</label>
                        <input type="number" min="1" max="120" name="prep_time_minutes" class="form-control" value="{{ old('prep_time_minutes', $store?->prep_time_minutes ?? 10) }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('Opens at') }}</label>
                        <input type="time" name="opens_at" class="form-control" value="{{ old('opens_at', $store?->opens_at ? substr($store->opens_at, 0, 5) : '') }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('Closes at') }}</label>
                        <input type="time" name="closes_at" class="form-control" value="{{ old('closes_at', $store?->closes_at ? substr($store->closes_at, 0, 5) : '') }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('Radius override (km)') }}</label>
                        <input type="number" step="0.1" min="0.5" max="50" name="radius_km" class="form-control" value="{{ old('radius_km', $store?->radius_km) }}">
                    </div>
                    <div class="col-md-3 d-flex flex-column justify-content-end">
                        <label class="d-flex align-items-center gap-2 mb-2">
                            <input type="checkbox" name="is_enabled" value="1" {{ old('is_enabled', $store?->is_enabled) ? 'checked' : '' }}>
                            {{ translate('Enabled') }}
                        </label>
                        <label class="d-flex align-items-center gap-2 mb-2">
                            <input type="checkbox" name="is_accepting_orders" value="1" {{ old('is_accepting_orders', $store?->is_accepting_orders ?? true) ? 'checked' : '' }}>
                            {{ translate('Accepting orders') }}
                        </label>
                    </div>
                    <div class="col-12 d-flex justify-content-end">
                        <button type="submit" class="btn btn--primary">{{ translate('Save') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
