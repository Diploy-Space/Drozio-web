@extends('layouts.admin.app')

@section('title', translate('Creator Payouts'))

@section('content')
    <div class="content container-fluid">
        <div class="mb-3 mb-sm-20">
            <h2 class="h1 mb-0 text-capitalize">{{ translate('Creator Commerce') }}</h2>
        </div>
        @include('admin-views.creator._menu')

        <div class="card">
            <div class="card-body">
                <form action="{{ url()->current() }}" method="GET" class="row g-2 mb-3">
                    <div class="col-md-4">
                        <input type="search" name="searchValue" value="{{ $searchValue }}" class="form-control" placeholder="{{ translate('Search by creator handle') }}">
                    </div>
                    <div class="col-md-3">
                        <select name="status" class="form-control">
                            <option value="">{{ translate('All Status') }}</option>
                            @foreach (['requested', 'approved', 'paid', 'rejected'] as $item)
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
                                <th>{{ translate('Payout') }}</th>
                                <th>{{ translate('Creator') }}</th>
                                <th>{{ translate('Amount') }}</th>
                                <th>{{ translate('Method') }}</th>
                                <th>{{ translate('Bank account') }}</th>
                                <th>{{ translate('Status') }}</th>
                                <th>{{ translate('Reference') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($payouts as $payout)
                                <tr>
                                    <td>#{{ $payout->id }}<br><small>{{ $payout->created_at?->format('d M Y H:i') }} UTC</small></td>
                                    <td>{{ '@'.$payout->creator?->handle }}</td>
                                    <td>{{ $payout->amount }}</td>
                                    <td>{{ $payout->method === 'wallet' ? translate('Wallet') : translate('Bank transfer') }}</td>
                                    <td>
                                        @if ($payout->method === 'bank_transfer' && $payout->details)
                                            {{ $payout->details['account_name'] ?? '' }}<br>
                                            <small>{{ $payout->details['bank_name'] ?? '' }} {{ $payout->details['account_number'] ?? '' }}</small>
                                        @else
                                            -
                                        @endif
                                    </td>
                                    <td>{{ translate(ucfirst($payout->status)) }}@if ($payout->rejection_reason)<br><small class="text-muted">{{ $payout->rejection_reason }}</small>@endif</td>
                                    <td><small>{{ $payout->reference ?? '-' }}</small></td>
                                    <td>
                                        @if ($payout->status === 'requested')
                                            <form action="{{ route('admin.settings.creator.payouts.approve', $payout->id) }}" method="POST" class="d-inline">
                                                @csrf
                                                <button type="submit" class="btn btn-sm btn-success">{{ translate('Approve') }}</button>
                                            </form>
                                        @endif
                                        @if ($payout->status === 'approved' && $payout->method === 'bank_transfer')
                                            <form action="{{ route('admin.settings.creator.payouts.paid', $payout->id) }}" method="POST" class="d-inline-flex gap-1">
                                                @csrf
                                                <input type="text" name="reference" required minlength="3" class="form-control form-control-sm" placeholder="{{ translate('Payment reference') }}" style="width:150px">
                                                <button type="submit" class="btn btn-sm btn--primary">{{ translate('Mark paid') }}</button>
                                            </form>
                                        @endif
                                        @if (in_array($payout->status, ['requested', 'approved'], true))
                                            <form action="{{ route('admin.settings.creator.payouts.reject', $payout->id) }}" method="POST" class="d-inline-flex gap-1">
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
                <div class="d-flex justify-content-end mt-3">{{ $payouts->links() }}</div>
            </div>
        </div>
    </div>
@endsection
