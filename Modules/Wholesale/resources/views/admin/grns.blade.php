@extends('layouts.admin.app')

@section('title', translate('Goods Receipts'))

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
                        <input type="search" name="searchValue" value="{{ $searchValue }}" class="form-control" placeholder="{{ translate('Search by GRN number or order') }}">
                    </div>
                    <div class="col-md-3">
                        <select name="status" class="form-control">
                            <option value="">{{ translate('All Status') }}</option>
                            @foreach (['draft', 'submitted', 'verified', 'disputed'] as $item)
                                <option value="{{ $item }}" {{ $status === $item ? 'selected' : '' }}>{{ translate(ucfirst($item)) }}</option>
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
                                <th>{{ translate('GRN number') }}</th>
                                <th>{{ translate('Order') }}</th>
                                <th>{{ translate('Receiver') }}</th>
                                <th>{{ translate('Accepted') }}</th>
                                <th>{{ translate('Shortage') }}</th>
                                <th>{{ translate('Damaged') }}</th>
                                <th>{{ translate('Status') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($grns as $grn)
                                <tr>
                                    <td>{{ $grn->grn_number }}</td>
                                    <td>#{{ $grn->order_id }}</td>
                                    <td>{{ $grn->receiver_name }}</td>
                                    <td>{{ $grn->items->sum('accepted_qty') }}</td>
                                    <td>{{ $grn->items->sum('shortage_qty') }}</td>
                                    <td>{{ $grn->items->sum('damaged_qty') }}</td>
                                    <td>{{ translate(ucfirst($grn->status)) }}</td>
                                    <td><a href="{{ route('admin.wholesale.fulfilment.grns.show', $grn->id) }}" class="btn btn-sm btn-outline--primary">{{ translate('View') }}</a></td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center text-muted">{{ translate('No records found') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="d-flex justify-content-end mt-3">{{ $grns->links() }}</div>
            </div>
        </div>
    </div>
@endsection
