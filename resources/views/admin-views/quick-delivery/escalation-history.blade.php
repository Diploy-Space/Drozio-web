@extends('layouts.admin.app')

@section('title', translate('Escalation History'))

@section('content')
    <div class="content container-fluid">
        <div class="mb-3 mb-sm-20">
            <h2 class="h1 mb-0 text-capitalize">{{ translate('Quick Delivery') }}</h2>
        </div>
        @include('admin-views.quick-delivery._menu')

        <div class="card">
            <div class="card-body">
                <form action="{{ url()->current() }}" method="GET" class="row g-2 mb-3">
                    <div class="col-md-3">
                        <input type="search" name="searchValue" value="{{ $searchValue }}" class="form-control" placeholder="{{ translate('Search by order number') }}">
                    </div>
                    <div class="col-md-3">
                        <select name="channel" class="form-control">
                            <option value="">{{ translate('All Channels') }}</option>
                            @foreach ($channels as $channel)
                                <option value="{{ $channel }}" {{ ($filters['channel'] ?? null) === $channel ? 'selected' : '' }}>{{ translate(ucwords(str_replace('_', ' ', $channel))) }}</option>
                            @endforeach
                        </select>
                    </div>
                    <div class="col-md-3">
                        <select name="status" class="form-control">
                            <option value="">{{ translate('All Status') }}</option>
                            @foreach (['queued', 'sent', 'failed', 'skipped'] as $status)
                                <option value="{{ $status }}" {{ ($filters['status'] ?? null) === $status ? 'selected' : '' }}>{{ translate(ucfirst($status)) }}</option>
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
                                <th>{{ translate('Date') }}</th>
                                <th>{{ translate('Order') }}</th>
                                <th>{{ translate('Channel') }}</th>
                                <th>{{ translate('Attempt') }}</th>
                                <th>{{ translate('Status') }}</th>
                                <th>{{ translate('Provider') }}</th>
                                <th>{{ translate('Reference') }}</th>
                                <th>{{ translate('Error') }}</th>
                            </tr>
                        </thead>
                        <tbody>
                            @forelse ($escalations as $escalation)
                                <tr>
                                    <td>{{ $escalation->created_at?->format('d M Y H:i:s') }} UTC</td>
                                    <td>#{{ $escalation->order_id }}</td>
                                    <td>{{ translate(ucwords(str_replace('_', ' ', $escalation->channel))) }}</td>
                                    <td>{{ $escalation->attempt }}</td>
                                    <td>{{ translate(ucfirst($escalation->status)) }}</td>
                                    <td>{{ $escalation->provider ?? '-' }}</td>
                                    <td><small>{{ $escalation->provider_reference ?? '-' }}</small></td>
                                    <td><small>{{ $escalation->error_message ?? '-' }}</small></td>
                                </tr>
                            @empty
                                <tr><td colspan="8" class="text-center text-muted">{{ translate('No records found') }}</td></tr>
                            @endforelse
                        </tbody>
                    </table>
                </div>
                <div class="d-flex justify-content-end mt-3">{{ $escalations->links() }}</div>
            </div>
        </div>
    </div>
@endsection
