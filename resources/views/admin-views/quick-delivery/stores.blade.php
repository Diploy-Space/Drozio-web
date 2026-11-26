@extends('layouts.admin.app')

@section('title', translate('Quick Stores'))

@section('content')
    <div class="content container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-3 mb-sm-20">
            <h2 class="h1 mb-0 text-capitalize">{{ translate('Quick Delivery') }}</h2>
            <a href="{{ route('admin.settings.quick-delivery.stores.form') }}" class="btn btn--primary">{{ translate('Add Quick Store') }}</a>
        </div>
        @include('admin-views.quick-delivery._menu')

        <div class="card">
            <div class="card-body">
                <form action="{{ url()->current() }}" method="GET" class="row g-2 mb-3">
                    <div class="col-md-5">
                        <input type="search" name="searchValue" value="{{ $searchValue }}" class="form-control" placeholder="{{ translate('Search by shop name or PIN code') }}">
                    </div>
                    <div class="col-md-3">
                        <select name="is_enabled" class="form-control">
                            <option value="">{{ translate('All Status') }}</option>
                            <option value="1" {{ ($filters['is_enabled'] ?? null) === '1' ? 'selected' : '' }}>{{ translate('Enabled') }}</option>
                            <option value="0" {{ ($filters['is_enabled'] ?? null) === '0' ? 'selected' : '' }}>{{ translate('Disabled') }}</option>
                        </select>
                    </div>
                    <div class="col-md-2 d-flex gap-2">
                        <button type="submit" class="btn btn--primary">{{ translate('Filter') }}</button>
                        <a href="{{ url()->current() }}" class="btn btn-outline-secondary">{{ translate('Reset') }}</a>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-hover table-borderless align-middle">
                        <thead class="text-capitalize">
                            <tr>
                                <th>{{ translate('Shop') }}</th>
                                <th>{{ translate('Service zone') }}</th>
                                <th>{{ translate('Location') }}</th>
                                <th>{{ translate('PIN code') }}</th>
                                <th>{{ translate('Products') }}</th>
                                <th>{{ translate('Accepting orders') }}</th>
                                <th>{{ translate('Status') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($stores as $store)
                                <tr>
                                    <td>{{ $store->shop?->name }}</td>
                                    <td>{{ $store->serviceZone?->name ?? translate('Default') }}</td>
                                    <td><small>{{ $store->latitude }}, {{ $store->longitude }}</small></td>
                                    <td>{{ $store->pincode ?? '-' }}</td>
                                    <td>{{ $store->inventory_count }}</td>
                                    <td>{{ $store->is_accepting_orders ? translate('Yes') : translate('No') }}</td>
                                    <td>
                                        <form action="{{ route('admin.settings.quick-delivery.stores.status', $store->id) }}" method="POST">
                                            @csrf
                                            <input type="hidden" name="status" value="{{ $store->is_enabled ? 0 : 1 }}">
                                            <button type="submit" class="btn btn-sm {{ $store->is_enabled ? 'btn-success' : 'btn-outline-secondary' }}">
                                                {{ $store->is_enabled ? translate('Enabled') : translate('Disabled') }}
                                            </button>
                                        </form>
                                    </td>
                                    <td class="d-flex gap-2">
                                        <a href="{{ route('admin.settings.quick-delivery.stores.form', $store->id) }}" class="btn btn-sm btn-outline--primary">{{ translate('Edit') }}</a>
                                        <a href="{{ route('admin.settings.quick-delivery.inventory.index', $store->id) }}" class="btn btn-sm btn-outline-info">{{ translate('Inventory') }}</a>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center text-muted">{{ translate('No records found') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="d-flex justify-content-end mt-3">{{ $stores->links() }}</div>
            </div>
        </div>
    </div>
@endsection
