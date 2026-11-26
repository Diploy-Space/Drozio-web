@extends('layouts.admin.app')

@section('title', translate('Finance Verification'))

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
                        <input type="search" name="searchValue" value="{{ $searchValue }}" class="form-control" placeholder="{{ translate('Search by UTR or order') }}">
                    </div>
                    <div class="col-md-3">
                        <select name="status" class="form-control">
                            <option value="">{{ translate('All Status') }}</option>
                            @foreach (['pending', 'approved', 'rejected'] as $item)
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
                                <th>{{ translate('Order') }}</th>
                                <th>{{ translate('UTR reference') }}</th>
                                <th>{{ translate('Payment date') }}</th>
                                <th>{{ translate('Amount') }}</th>
                                <th>{{ translate('Order balance') }}</th>
                                <th>{{ translate('Receipt') }}</th>
                                <th>{{ translate('Status') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($payments as $payment)
                                <tr>
                                    <td>#{{ $payment->order_id }}</td>
                                    <td>{{ $payment->utr_reference }}</td>
                                    <td>{{ $payment->payment_date?->format('d M Y') }}</td>
                                    <td>{{ $payment->amount }}</td>
                                    <td>{{ number_format(max(0, (float) $payment->order?->order_amount - (float) $payment->order?->paid_amount), 2) }}</td>
                                    <td><a href="{{ route('admin.wholesale.fulfilment.payments.receipt', $payment->id) }}" target="_blank" rel="noopener">{{ translate('View') }}</a></td>
                                    <td>
                                        {{ translate(ucfirst($payment->status)) }}
                                        @if ($payment->approved_amount)
                                            <br><small>{{ $payment->approved_amount }}</small>
                                        @endif
                                        @if ($payment->rejection_reason)
                                            <br><small class="text-muted">{{ $payment->rejection_reason }}</small>
                                        @endif
                                    </td>
                                    <td>
                                        @if ($payment->status === 'pending')
                                            <form action="{{ route('admin.wholesale.fulfilment.payments.approve', $payment->id) }}" method="POST" class="d-inline-flex gap-1">
                                                @csrf
                                                <input type="number" step="0.01" min="0.01" max="{{ $payment->amount }}" name="approved_amount" value="{{ $payment->amount }}" class="form-control form-control-sm" style="width:130px" required>
                                                <button type="submit" class="btn btn-sm btn-success">{{ translate('Approve') }}</button>
                                            </form>
                                            <form action="{{ route('admin.wholesale.fulfilment.payments.reject', $payment->id) }}" method="POST" class="d-inline-flex gap-1">
                                                @csrf
                                                <input type="text" name="reason" required minlength="3" class="form-control form-control-sm" placeholder="{{ translate('Reason') }}" style="width:150px">
                                                <button type="submit" class="btn btn-sm btn-outline-danger">{{ translate('Reject') }}</button>
                                            </form>
                                        @endif
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center text-muted">{{ translate('No records found') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="d-flex justify-content-end mt-3">{{ $payments->links() }}</div>
            </div>
        </div>
    </div>
@endsection
