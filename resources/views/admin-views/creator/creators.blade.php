@extends('layouts.admin.app')

@section('title', translate('Creators'))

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
                        <input type="search" name="searchValue" value="{{ $searchValue }}" class="form-control" placeholder="{{ translate('Search by handle or name') }}">
                    </div>
                    <div class="col-md-3">
                        <select name="status" class="form-control">
                            <option value="">{{ translate('All Status') }}</option>
                            @foreach (['pending', 'approved', 'rejected', 'suspended'] as $item)
                                <option value="{{ $item }}" {{ $status === $item ? 'selected' : '' }}>{{ translate(ucfirst($item)) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3 d-flex gap-2">
                        <button type="submit" class="btn btn--primary">{{ translate('Filter') }}</button>
                        <a href="{{ url()->current() }}" class="btn btn-outline-secondary">{{ translate('Reset') }}</a>
                    </div>
                </form>

                <div class="table-responsive">
                    <table class="table table-hover table-borderless align-middle">
                        <thead class="text-capitalize">
                            <tr>
                                <th>{{ translate('Creator') }}</th>
                                <th>{{ translate('Customer') }}</th>
                                <th>{{ translate('Followers') }}</th>
                                <th>{{ translate('Reels') }}</th>
                                <th>{{ translate('Available balance') }}</th>
                                <th>{{ translate('Pending balance') }}</th>
                                <th>{{ translate('Status') }}</th>
                                <th></th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($creators as $creator)
                                <tr>
                                    <td>{{ '@'.$creator->handle }}<br><small class="text-muted">{{ $creator->display_name }}</small></td>
                                    <td>{{ $creator->user?->f_name }} {{ $creator->user?->l_name }}<br><small>{{ $creator->user?->phone }}</small></td>
                                    <td>{{ $creator->follower_count }}</td>
                                    <td>{{ $creator->reel_count }}</td>
                                    <td>{{ $balances[$creator->id]['available'] }}</td>
                                    <td>{{ $balances[$creator->id]['pending'] }}</td>
                                    <td>{{ translate(ucfirst($creator->status)) }}@if ($creator->rejection_reason)<br><small class="text-muted">{{ $creator->rejection_reason }}</small>@endif</td>
                                    <td>
                                        <form action="{{ route('admin.settings.creator.creators.review', $creator->id) }}" method="POST" class="d-flex gap-2 align-items-center">
                                            @csrf
                                            <input type="text" name="reason" class="form-control form-control-sm" placeholder="{{ translate('Reason (for reject or suspend)') }}" style="min-width:160px">
                                            <button type="submit" name="action" value="approve" class="btn btn-sm btn-success">{{ translate('Approve') }}</button>
                                            <button type="submit" name="action" value="reject" class="btn btn-sm btn-outline-danger">{{ translate('Reject') }}</button>
                                            <button type="submit" name="action" value="suspend" class="btn btn-sm btn-outline-warning">{{ translate('Suspend') }}</button>
                                        </form>
                                    </td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center text-muted">{{ translate('No records found') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="d-flex justify-content-end mt-3">{{ $creators->links() }}</div>
            </div>
        </div>
    </div>
@endsection
