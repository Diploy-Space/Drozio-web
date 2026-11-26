@extends('layouts.admin.app')

@section('title', translate('Quick Inventory'))

@section('content')
    <div class="content container-fluid">
        <div class="d-flex justify-content-between align-items-center mb-3 mb-sm-20">
            <h2 class="h1 mb-0">{{ translate('Quick Inventory') }} - {{ $store->shop?->name }}</h2>
            <a href="{{ route('admin.settings.quick-delivery.stores.index') }}" class="btn btn--secondary">{{ translate('Back') }}</a>
        </div>

        <div class="card mb-3">
            <div class="card-body">
                <form action="{{ route('admin.settings.quick-delivery.inventory.save', $store->id) }}" method="POST" class="row g-3 align-items-end">
                    @csrf
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('Product ID') }}</label>
                        <input type="number" min="1" name="product_id" class="form-control" value="{{ old('product_id') }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('Stock quantity') }}</label>
                        <input type="number" min="0" name="stock_quantity" class="form-control" value="{{ old('stock_quantity', 0) }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="d-flex align-items-center gap-2 mb-2">
                            <input type="checkbox" name="is_active" value="1" checked>
                            {{ translate('Active') }}
                        </label>
                    </div>
                    <div class="col-md-3 text-end">
                        <button type="submit" class="btn btn--primary">{{ translate('Save') }}</button>
                    </div>
                </form>
            </div>
        </div>

        <div class="card">
            <div class="card-body">
                <form action="{{ url()->current() }}" method="GET" class="row g-2 mb-3">
                    <div class="col-md-5">
                        <input type="search" name="searchValue" value="{{ $searchValue }}" class="form-control" placeholder="{{ translate('Search by product name') }}">
                    </div>
                    <div class="col-md-2">
                        <button type="submit" class="btn btn--primary">{{ translate('Filter') }}</button>
                    </div>
                </form>
                <div class="table-responsive">
                    <table class="table table-hover table-borderless align-middle">
                        <thead class="text-capitalize">
                            <tr>
                                <th>{{ translate('Product') }}</th>
                                <th>{{ translate('Stock quantity') }}</th>
                                <th>{{ translate('Reserved') }}</th>
                                <th>{{ translate('Available') }}</th>
                                <th>{{ translate('Status') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($items as $item)
                                <tr>
                                    <td>{{ $item->product?->name }} <small class="text-muted">#{{ $item->product_id }}</small></td>
                                    <td>{{ $item->stock_quantity }}</td>
                                    <td>{{ $item->reserved_quantity }}</td>
                                    <td>{{ $item->availableQuantity() }}</td>
                                    <td>{{ $item->is_active ? translate('Active') : translate('Inactive') }}</td>
                                    <td>
                                        <form action="{{ route('admin.settings.quick-delivery.inventory.delete', [$store->id, $item->id]) }}" method="POST">
                                            @csrf
                                            @method('DELETE')
                                            <button type="submit" class="btn btn-sm btn-outline-danger">{{ translate('Delete') }}</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="6" class="text-center text-muted">{{ translate('No records found') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="d-flex justify-content-end mt-3">{{ $items->links() }}</div>
            </div>
        </div>
    </div>
@endsection
