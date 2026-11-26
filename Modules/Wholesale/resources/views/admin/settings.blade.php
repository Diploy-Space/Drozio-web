@extends('layouts.admin.app')

@section('title', translate('Fulfilment Settings'))

@section('content')
    <div class="content container-fluid">
        <div class="mb-3 mb-sm-20">
            <h2 class="h1 mb-0 text-capitalize">{{ translate('Wholesale Fulfilment') }}</h2>
        </div>
        @include('wholesale::admin._menu')

        <div class="card">
            <div class="card-body">
                <form action="{{ route('admin.wholesale.fulfilment.settings.save') }}" method="POST" class="row g-3">
                    @csrf
                    <div class="col-12">
                        <label class="form-label d-block">{{ translate('Enabled fulfilment methods') }}</label>
                        @foreach (\Modules\Wholesale\app\Models\Fulfilment::METHODS as $item)
                            <label class="d-inline-flex align-items-center gap-2 me-4">
                                <input type="checkbox" name="enabled_methods[]" value="{{ $item }}" {{ in_array($item, $settings['enabled_methods'], true) ? 'checked' : '' }}>
                                {{ translate(ucfirst(str_replace('_', ' ', $item))) }}
                            </label>
                        @endforeach
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('Pickup hold (days)') }}</label>
                        <input type="number" min="1" max="60" name="pickup_hold_days" class="form-control" value="{{ old('pickup_hold_days', $settings['pickup_hold_days']) }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('Maximum dispatch document size (MB)') }}</label>
                        <input type="number" min="1" max="20" name="max_dispatch_document_mb" class="form-control" value="{{ old('max_dispatch_document_mb', $settings['max_dispatch_document_mb']) }}" required>
                    </div>
                    <div class="col-md-6">
                        <label class="form-label">{{ translate('Warehouse name') }}</label>
                        <input type="text" name="warehouse_name" class="form-control" value="{{ old('warehouse_name', $settings['warehouse_name']) }}">
                    </div>
                    <div class="col-md-8">
                        <label class="form-label">{{ translate('Warehouse address') }}</label>
                        <input type="text" name="warehouse_address" class="form-control" value="{{ old('warehouse_address', $settings['warehouse_address']) }}">
                    </div>
                    <div class="col-md-4">
                        <label class="form-label">{{ translate('Warehouse phone') }}</label>
                        <input type="text" name="warehouse_phone" class="form-control" value="{{ old('warehouse_phone', $settings['warehouse_phone']) }}">
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('Advance required (%)') }}</label>
                        <input type="number" step="0.01" min="0" max="100" name="advance_percent" class="form-control" value="{{ old('advance_percent', $settings['advance_percent']) }}" required>
                    </div>
                    <div class="col-md-3">
                        <label class="form-label">{{ translate('Maximum receipt size (MB)') }}</label>
                        <input type="number" min="1" max="20" name="max_receipt_mb" class="form-control" value="{{ old('max_receipt_mb', $settings['max_receipt_mb']) }}" required>
                    </div>
                    <div class="col-12 d-flex justify-content-end">
                        <button type="submit" class="btn btn--primary">{{ translate('Save') }}</button>
                    </div>
                </form>
            </div>
        </div>
    </div>
@endsection
