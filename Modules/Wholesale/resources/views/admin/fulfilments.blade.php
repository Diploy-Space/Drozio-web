@extends('layouts.admin.app')

@section('title', translate('Wholesale Fulfilment'))

@section('content')
    <div class="content container-fluid">
        <div class="mb-3 mb-sm-20">
            <h2 class="h1 mb-0 text-capitalize">{{ translate('Wholesale Fulfilment') }}</h2>
        </div>
        @include('wholesale::admin._menu')

        <div class="card">
            <div class="card-body">
                <form action="{{ url()->current() }}" method="GET" class="row g-2 mb-3">
                    <div class="col-md-4">
                        <input type="search" name="searchValue" value="{{ $searchValue }}" class="form-control" placeholder="{{ translate('Search by order, LR or AWB number') }}">
                    </div>
                    <div class="col-md-3">
                        <select name="method" class="form-control">
                            <option value="">{{ translate('All Methods') }}</option>
                            @foreach (\Modules\Wholesale\app\Models\Fulfilment::METHODS as $item)
                                <option value="{{ $item }}" {{ $method === $item ? 'selected' : '' }}>{{ translate(ucfirst(str_replace('_', ' ', $item))) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <button type="submit" class="btn btn--primary">{{ translate('Filter') }}</button>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-hover table-borderless align-middle">
                        <thead class="text-capitalize">
                            <tr>
                                <th>{{ translate('Order') }}</th>
                                <th>{{ translate('Method') }}</th>
                                <th>{{ translate('Status') }}</th>
                                <th>{{ translate('Transporter') }}</th>
                                <th>{{ translate('LR or AWB number') }}</th>
                                <th>{{ translate('Expected delivery') }}</th>
                                <th>{{ translate('Charges') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($fulfilments as $fulfilment)
                                <tr>
                                    <td>#{{ $fulfilment->order_id }}</td>
                                    <td>{{ translate(ucfirst(str_replace('_', ' ', $fulfilment->method))) }}</td>
                                    <td>{{ translate(ucfirst(str_replace('_', ' ', $fulfilment->status))) }}</td>
                                    <td>{{ $fulfilment->transporter_name ?? $fulfilment->courier_name ?? '-' }}</td>
                                    <td>{{ $fulfilment->lr_number ?? $fulfilment->awb_number ?? '-' }}</td>
                                    <td>{{ $fulfilment->expected_delivery_date?->format('d M Y') ?? '-' }}</td>
                                    <td>{{ $fulfilment->transport_charges }}</td>
                                </tr>
                            @empty
                                <tr><td colspan="7" class="text-center text-muted">{{ translate('No records found') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="d-flex justify-content-end mt-3">{{ $fulfilments->links() }}</div>
            </div>
        </div>
    </div>
@endsection
